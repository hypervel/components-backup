<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Hypervel\Contracts\Auth\Authenticatable;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Attributes\UseFactory;
use Hypervel\Database\Eloquent\Casts\Attribute;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Database\Eloquent\Relations\MorphTo;
use Hypervel\Passport\Database\Factories\ClientFactory;
use SensitiveParameter;
use Symfony\Component\Uid\Uuid;

use function hash;
use function hash_equals;
use function in_array;

#[UseColumns(ClientColumns::class)]
#[UseFactory(ClientFactory::class)]
class Client extends Model
{
    use ResolvesInheritedScopes;

    /**
     * The database table used by the model.
     */
    protected ?string $table = 'oauth_clients';

    /**
     * The temporary plain-text client secret.
     *
     * This is only available during the request that created the client.
     */
    public ?string $plainSecret = null;

    /**
     * Keep the client cache in step with stored clients.
     */
    protected static function booted(): void
    {
        static::created(static function (self $client): void {
            // Missing credentials are memoized locally, never in the shared cache.
            app(PassportCache::class)->forgetClientMemo((string) $client->getKey());
        });

        static::updated(static function (self $client): void {
            app(PassportCache::class)->forgetClient((string) $client->getKey(), $client->getConnection());
        });

        static::deleted(static function (self $client): void {
            app(PassportCache::class)->forgetClient((string) $client->getKey(), $client->getConnection());
        });
    }

    // The deprecated user() relation is omitted; use owner().

    /**
     * Get the owner of the registered client.
     *
     * @return MorphTo<Model, $this>
     */
    public function owner(): MorphTo
    {
        return $this->morphTo('owner', 'owner_type', 'owner_id');
    }

    // The deprecated authCodes() relation is omitted.

    /**
     * Get the authorizations granted to the client.
     *
     * @return HasMany<Consent, $this>
     */
    public function consents(): HasMany
    {
        $consent = Passport::consent();

        return new HasMany($consent->newQuery(), $this, $consent->qualifyColumn('client_id'), 'id');
    }

    /**
     * Get all of the tokens that belong to the client.
     *
     * @return TokenRelation<$this>
     */
    public function tokens(): TokenRelation
    {
        // Match authentication lookups even when the client uses another connection.
        $token = Passport::token();

        return new TokenRelation($token->newQuery(), $this, $token->qualifyColumn('client_id'), 'id');
    }

    /**
     * Interact with the client's secret.
     *
     * @return Attribute<never, null|string>
     */
    protected function secret(): Attribute
    {
        return Attribute::make(
            set: function (#[SensitiveParameter] ?string $value): ?string {
                $this->plainSecret = $value;

                // Generated secrets already resist guessing; password hashing would only add worker-blocking CPU cost.
                return $value === null ? null : hash('sha256', $value);
            },
        );
    }

    // Pre-13 redirect and grant-type accessors are omitted; both columns are arrays.

    /**
     * Determine if the client is a "first party" client.
     */
    public function firstParty(): bool
    {
        // Dynamically registered clients have no owner but are not trusted application clients.
        return $this->owner_id === null && ! $this->third_party;
    }

    /**
     * Derive the lookup key for an on-demand registration.
     */
    public function registrationIdFor(string $namespace, string $identifier): string
    {
        return Uuid::v5(Uuid::fromString($namespace), $identifier)->toRfc4122();
    }

    /**
     * Determine if the client was registered on first approval.
     */
    public function stateless(): bool
    {
        return $this->registration_id !== null;
    }

    /**
     * Determine if the client should skip the authorization prompt.
     *
     * @param Scope[] $scopes
     */
    public function skipsAuthorization(Authenticatable $user, array $scopes): bool
    {
        return false;
    }

    /**
     * Determine if the client has the given grant type.
     */
    public function hasGrantType(string $grantType): bool
    {
        return in_array($grantType, $this->grant_types, true);
    }

    /**
     * Determine whether the client has the given scope.
     */
    public function hasScope(string $scope): bool
    {
        $scopes = $this->scopes;

        return $scopes === null || $this->scopeExistsIn($scope, $scopes);
    }

    /**
     * Determine whether the client accepts users from the given provider.
     */
    public function supportsProvider(?string $provider): bool
    {
        return $this->provider === null || $this->provider === $provider;
    }

    /**
     * Determine if the client is a confidential client.
     */
    public function confidential(): bool
    {
        if (($method = $this->token_endpoint_auth_method) !== null) {
            return $method !== 'none';
        }

        return (bool) $this->secret;
    }

    /**
     * Determine whether the supplied client secret matches the stored digest.
     */
    public function secretMatches(#[SensitiveParameter] string $secret): bool
    {
        return $this->secret !== null && hash_equals($this->secret, hash('sha256', $secret));
    }

    /**
     * Revoke the client and its ability to authenticate tokens.
     */
    public function revoke(): void
    {
        $this->forceFill(['revoked' => true])->save();
    }

    /**
     * Get the current connection name for the model.
     */
    public function getConnectionName(): ?string
    {
        return parent::getConnectionName() ?? config()->nullableString('passport.connection');
    }
}
