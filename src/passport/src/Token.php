<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Database\Eloquent\Relations\HasOne;
use Hypervel\Passport\Events\AccessTokenRevoked;
use Hypervel\Support\Facades\Event;

use function in_array;

#[UseColumns(TokenColumns::class)]
class Token extends Model
{
    use ResolvesInheritedScopes;

    /**
     * The database table used by the model.
     */
    protected ?string $table = 'oauth_access_tokens';

    /**
     * Keep the token cache in step with stored tokens and announce revocations.
     */
    protected static function booted(): void
    {
        static::created(static function (self $token): void {
            // Missing credentials are memoized locally, never in the shared cache.
            app(PassportCache::class)->forgetTokenMemo((string) $token->getKey());
        });

        static::updated(static function (self $token): void {
            $tokenId = (string) $token->getKey();
            $connection = $token->getConnection();
            app(PassportCache::class)->forgetToken($tokenId, $connection);

            if ($token->wasChanged('revoked') && $token->revoked) {
                $connection->afterCommitOrNow(static function () use ($tokenId): void {
                    if (Event::hasListeners(AccessTokenRevoked::class)) {
                        Event::dispatch(new AccessTokenRevoked($tokenId));
                    }
                });
            }
        });

        static::deleted(static function (self $token): void {
            app(PassportCache::class)->forgetToken((string) $token->getKey(), $token->getConnection());
        });
    }

    /**
     * Get the client that the token belongs to.
     *
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        // Match client authentication even when credentials use another connection.
        $client = Passport::client();

        return $this->newBelongsTo(
            $client->newQuery(),
            $this,
            'client_id',
            'id',
            'client'
        );
    }

    /**
     * Get the refresh token associated with the token.
     *
     * @return HasOne<RefreshToken, $this>
     */
    public function refreshToken(): HasOne
    {
        return $this->hasOne(Passport::refreshTokenModel(), 'access_token_id', 'id');
    }

    // The deprecated user() relation is omitted; the guard resolves the recorded provider.

    /**
     * Determine if the token has a given scope.
     */
    public function can(string $scope): bool
    {
        $scopes = isset($this->attributes['scopes']) ? $this->scopes : null;

        if ($scopes === null || $scopes === []) {
            return false;
        }

        return in_array('*', $scopes, true) || $this->scopeExistsIn($scope, $scopes);
    }

    /**
     * Determine if the token is missing a given scope.
     */
    public function cant(string $scope): bool
    {
        return ! $this->can($scope);
    }

    /**
     * Revoke the token instance.
     */
    public function revoke(): void
    {
        $this->forceFill(['revoked' => true])->save();
    }

    /**
     * Find an access token for authentication.
     */
    public static function findToken(string $id): ?static
    {
        return app(PassportCache::class)->findToken(static::class, $id);
    }

    /**
     * Clear the cached access token after a query mutation.
     */
    public static function clearTokenCache(string $id): void
    {
        app(PassportCache::class)->forgetToken($id, (new static)->getConnection());
    }

    /**
     * Get the current connection name for the model.
     */
    public function getConnectionName(): ?string
    {
        return parent::getConnectionName() ?? config()->nullableString('passport.connection');
    }
}
