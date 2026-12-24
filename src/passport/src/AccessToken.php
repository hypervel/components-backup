<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Hypervel\Contracts\Container\Transient;
use Hypervel\Contracts\Support\Arrayable;
use Hypervel\Contracts\Support\Jsonable;
use Hypervel\Passport\Contracts\ScopeAuthorizable;
use Hypervel\Passport\Events\AccessTokenRevoked;
use Hypervel\Support\Facades\Event;
use JsonSerializable;
use Psr\Http\Message\ServerRequestInterface;

use function in_array;
use function json_encode;

/**
 * @template-covariant TValue = mixed
 *
 * @implements Arrayable<array<string, TValue>>
 */
class AccessToken implements ScopeAuthorizable, Arrayable, Jsonable, JsonSerializable, Transient
{
    use ResolvesInheritedScopes;

    /**
     * All the attributes set on the access token instance.
     *
     * @var array<string, TValue>
     */
    protected array $attributes = [];

    /**
     * Create a new access token instance.
     *
     * @param array<string, TValue> $attributes
     * @param null|Token $token the stored token to use when the claims carry no token ID, as in tests
     */
    public function __construct(array $attributes = [], protected ?Token $token = null)
    {
        foreach ($attributes as $key => $value) {
            $this->attributes[$key] = $value;
        }
    }

    /**
     * Create a new access token instance from the incoming PSR-7 request.
     */
    public static function fromPsrRequest(ServerRequestInterface $request): static
    {
        return new static($request->getAttributes());
    }

    // Unlike upstream, unknown properties and methods are not forwarded to the stored token, since that let
    // a property read run a query. The validated claims have methods, and token() returns the stored token.

    /**
     * Get the ID of the access token.
     */
    public function id(): ?string
    {
        return $this->attributes['oauth_access_token_id'] ?? null;
    }

    /**
     * Get the ID of the client the token was issued to.
     */
    public function clientId(): int|string|null
    {
        return $this->attributes['oauth_client_id'] ?? null;
    }

    /**
     * Get the ID of the user the token was issued for.
     */
    public function userId(): int|string|null
    {
        return $this->attributes['oauth_user_id'] ?? null;
    }

    /**
     * Get the scopes granted to the token.
     *
     * @return list<string>
     */
    public function scopes(): array
    {
        return $this->attributes['oauth_scopes'] ?? [];
    }

    /**
     * Get the resources the token is intended for.
     *
     * @return list<string>
     */
    public function audiences(): array
    {
        return $this->attributes['oauth_audiences'] ?? [];
    }

    /**
     * Determine if the token has a given scope.
     */
    public function can(string $scope): bool
    {
        if (empty($this->attributes['oauth_scopes'])) {
            return false;
        }

        return in_array('*', $this->attributes['oauth_scopes'], true)
            || $this->scopeExistsIn($scope, $this->attributes['oauth_scopes']);
    }

    /**
     * Determine if the token is missing a given scope.
     */
    public function cant(string $scope): bool
    {
        return ! $this->can($scope);
    }

    /**
     * Determine if the token is a transient JWT token.
     */
    public function transient(): bool
    {
        return false;
    }

    /**
     * Revoke the token instance.
     */
    public function revoke(): bool
    {
        if (! isset($this->attributes['oauth_access_token_id'])) {
            return false;
        }

        if ($this->token) {
            $this->token->revoke();

            return true;
        }

        $token = Passport::token();
        $tokenId = $this->attributes['oauth_access_token_id'];
        $revoked = (bool) $token->newQuery()->whereKey($tokenId)->where('revoked', false)->update(['revoked' => true]);

        if ($revoked) {
            $token::clearTokenCache($tokenId);
            $token->getConnection()->afterCommitOrNow(static function () use ($tokenId): void {
                if (Event::hasListeners(AccessTokenRevoked::class)) {
                    Event::dispatch(new AccessTokenRevoked($tokenId));
                }
            });
        }

        return $revoked;
    }

    /**
     * Get the stored token.
     */
    public function token(): ?Token
    {
        if (isset($this->attributes['oauth_access_token_id'])) {
            // The model lookup owns memo invalidation and bypasses caches inside transactions.
            return $this->token = Passport::tokenModel()::findToken($this->attributes['oauth_access_token_id']);
        }

        return $this->token;
    }

    /**
     * Convert the access token instance to an array.
     *
     * @return array<string, TValue>
     */
    public function toArray(): array
    {
        return $this->attributes;
    }

    /**
     * Convert the object into something JSON serializable.
     *
     * @return array<string, TValue>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Convert the access token instance to JSON.
     */
    public function toJson(int $options = 0): string
    {
        return json_encode($this->jsonSerialize(), $options);
    }
}
