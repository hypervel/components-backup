<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Hypervel\Context\RequestContext;
use Hypervel\Contracts\Auth\Authenticatable;
use Hypervel\Contracts\Encryption\DecryptException;
use Hypervel\Contracts\Encryption\StringEncrypter;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Columns\ColumnMap;
use Hypervel\Passport\Contracts\OAuthenticatable;
use Hypervel\Support\Arr;
use Hypervel\Support\Facades\Date;
use Hypervel\Support\Str;
use InvalidArgumentException;
use RuntimeException;

use function array_key_exists;
use function array_keys;
use function array_values;
use function is_array;
use function is_int;
use function is_null;
use function is_string;
use function json_decode;
use function json_encode;
use function rtrim;
use function sprintf;
use function str_starts_with;
use function strlen;
use function strtr;
use function substr;

class ClientRepository
{
    public const string STATELESS_PREFIX = 'passport_sc_';

    protected const string STATELESS_CONTEXT_KEY_PREFIX = '__passport.stateless.';

    protected const string STATELESS_NAMESPACE = 'e62ba4a3-dafc-4450-8638-0e73b8a9aed1';

    protected const string RESOLVED_NAMESPACE = '7f3c1b0e-5a2d-4c8e-9b61-2d4f8a6e0c13';

    /**
     * Get a client by the given ID.
     */
    public function find(string|int $id): ?Client
    {
        if ($this->isStatelessIdentifier($id)) {
            return $this->findStateless((string) $id);
        }

        if ($this->isResolvableIdentifier($id)) {
            return $this->findResolved((string) $id);
        }

        return $this->findStored($id);
    }

    /**
     * Look up a stored client by its database key.
     */
    protected function findStored(string|int $id): ?Client
    {
        $model = Passport::clientModel();

        return app(PassportCache::class)->findClient($model, $id, static function () use ($model, $id): ?Client {
            // A client's key is always a UUID, so anything else is not a stored client.
            if (! Str::isUuid((string) $id)) {
                return null;
            }

            // Authentication must observe client revocation and secret changes without replica lag.
            return (new $model)->newQuery()->useWritePdo()->find($id)?->unsetRelations();
        });
    }

    /**
     * Determine if the given identifier should be passed to the client resolver.
     */
    public function isResolvableIdentifier(string|int $id): bool
    {
        return Passport::$clientResolver !== null
            && ! $this->isStatelessIdentifier($id)
            && ! Str::isUuid((string) $id);
    }

    /**
     * Get the client for the given identifier using the client resolver.
     */
    protected function findResolved(string $id): ?Client
    {
        $key = Passport::client()->registrationIdFor(static::RESOLVED_NAMESPACE, $id);
        $resolver = Passport::$clientResolver;
        $cache = app(PassportCache::class);
        // @phpstan-ignore argument.type (called only for an identifier the resolver handles)
        $client = $cache->rememberResolverDecision($key, $resolver, function () use ($resolver, $id, $cache, $key): ?Client {
            $stored = $cache->findRegistration($key);
            // @phpstan-ignore callable.nonCallable (called only for an identifier the resolver handles)
            $client = $resolver($id, $stored);
            if ($client === null || (! $client->exists && $stored !== null)) {
                return null;
            }

            $client = clone $client;

            return $client->exists ? $client : $this->prepareResolved($client, $id, $key);
        });

        if ($client?->exists) {
            $stored = $this->findStored($client->getKey());

            return $client->is($stored) ? $stored : null;
        }

        return $cache->findRegistration($key) ?? ($client === null ? null : clone $client);
    }

    /**
     * Restrict an unsaved resolved client to public authorization.
     */
    protected function prepareResolved(Client $client, string $id, string $key): ?Client
    {
        $name = $client->name ?? $id;
        $redirects = $client->redirect_uris ?? [];

        return $this->preparePublicClient($client, $key, $name, $redirects, $client->revoked);
    }

    /**
     * Get an active client by the given ID.
     */
    public function findActive(string|int $id): ?Client
    {
        $client = $this->find($id);

        return $client && ! $client->revoked && $this->allowsClient($client) ? $client : null;
    }

    /**
     * Determine whether the current request may use the client.
     */
    protected function allowsClient(Client $client): bool
    {
        if (Passport::$clientAuthenticationCallback !== null
            && ! (Passport::$clientAuthenticationCallback)($client)) {
            return false;
        }

        return Passport::tenancyIntegration()?->allowsClient($client) ?? true;
    }

    // Deprecated user lookup helpers are omitted; use the user's oauthApps() relation.

    /**
     * Get the latest active personal access client for the given user provider.
     *
     * @throws RuntimeException
     */
    public function personalAccessClient(string $provider): Client
    {
        return Passport::client()
            ->newQuery()
            ->useWritePdo()
            ->where('revoked', false)
            ->whereJsonContains('grant_types', 'personal_access')
            ->where(function (Builder $query) use ($provider): void {
                $query->when($provider === Passport::defaultProvider(), function (Builder $query): void {
                    $query->orWhereNull('provider');
                })->orWhere('provider', $provider);
            })
            ->latest()
            ->lazy(100)
            ->first(fn (Client $client): bool => $this->allowsClient($client))
            ?? throw new RuntimeException(
                "Personal access client not found for '{$provider}' user provider. Please create one."
            );
    }

    /**
     * Store a new client.
     *
     * @param string[] $grantTypes
     * @param string[] $redirectUris
     * @param null|OAuthenticatable $user
     */
    protected function create(
        string $name,
        array $grantTypes,
        array $redirectUris = [],
        ?string $provider = null,
        bool $confidential = true,
        ?Authenticatable $user = null
    ): Client {
        $client = Passport::client();

        $attributes = [
            'name' => $name,
            'secret' => $confidential ? Str::random(40) : null,
            'provider' => $provider,
            'redirect_uris' => $redirectUris,
            'grant_types' => $grantTypes,
        ];

        return match (true) {
            ! is_null($user) => $user->oauthApps()->forceCreate($attributes),
            default => $client->newQuery()->forceCreate($attributes),
        };
    }

    // redirectAndGrantAttributes() is omitted; it chose between the column layouts of client schemas older than Passport 13.

    /**
     * Store a new personal access token client.
     */
    public function createPersonalAccessGrantClient(string $name, ?string $provider = null): Client
    {
        return $this->create($name, ['personal_access'], [], $provider);
    }

    // Password-grant clients are omitted; use authorization code with PKCE or device authorization.

    /**
     * Store a new client credentials grant client.
     */
    public function createClientCredentialsGrantClient(string $name): Client
    {
        return $this->create($name, ['client_credentials']);
    }

    // Implicit-grant clients are omitted; use authorization code with PKCE.

    /**
     * Store a new device authorization grant client.
     *
     * @param null|OAuthenticatable $user
     */
    public function createDeviceAuthorizationGrantClient(
        string $name,
        bool $confidential = true,
        ?Authenticatable $user = null
    ): Client {
        return $this->create(
            $name,
            ['urn:ietf:params:oauth:grant-type:device_code', 'refresh_token'],
            [],
            null,
            $confidential,
            $user
        );
    }

    /**
     * Store a new authorization code grant client.
     *
     * @param string[] $redirectUris
     * @param null|OAuthenticatable $user
     */
    public function createAuthorizationCodeGrantClient(
        string $name,
        array $redirectUris,
        bool $confidential = true,
        ?Authenticatable $user = null,
        bool $enableDeviceFlow = false
    ): Client {
        $grantTypes = ['authorization_code', 'refresh_token'];

        if ($enableDeviceFlow) {
            $grantTypes[] = 'urn:ietf:params:oauth:grant-type:device_code';
        }

        return $this->create($name, $grantTypes, $redirectUris, null, $confidential, $user);
    }

    /**
     * Create a stateless authorization code grant client and get its identifier.
     *
     * @param string[] $redirectUris
     * @param array<string, mixed> $attributes
     *
     * @throws InvalidArgumentException
     */
    public function createStatelessAuthorizationCodeGrantClient(string $name, array $redirectUris, array $attributes = []): string
    {
        $redirectUris = array_values($redirectUris);

        if ($attributes !== []) {
            $client = Passport::client();
            /** @var ColumnMap $columns */
            $columns = $client::columnMap();
            $fixed = $this->publicClientAttributes('', $name, $redirectUris, false);

            foreach ($attributes as $attribute => $value) {
                if (! isset($columns->kinds[$attribute])) {
                    throw new InvalidArgumentException(sprintf('The stateless client attribute [%s] is not a column of [%s].', $attribute, $client::class));
                }

                if ($attribute === 'id' || array_key_exists($attribute, $fixed)) {
                    throw new InvalidArgumentException(sprintf('The stateless client attribute [%s] is set by Passport.', $attribute));
                }
            }

            // The identifier carries JSON, so the client is filled with what comes back: a value its column cannot take fails here.
            $client->forceFill(json_decode(json_encode($attributes, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR));
        }

        $payload = $this->encrypter()->encryptString(json_encode([
            'typ' => 'passport_client',
            'jti' => Str::random(40),
            'name' => $name,
            'redirect_uris' => $redirectUris,
            'attributes' => $attributes,
            'iat' => Date::now()->getTimestamp(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return static::STATELESS_PREFIX . rtrim(strtr($payload, '+/', '-_'), '=');
    }

    /**
     * Determine if the given identifier belongs to a stateless client.
     */
    public function isStatelessIdentifier(string|int $id): bool
    {
        return is_string($id) && str_starts_with($id, static::STATELESS_PREFIX);
    }

    /**
     * Get the stored or unsaved client for the given stateless identifier.
     */
    protected function findStateless(string $id): ?Client
    {
        $payload = RequestContext::getOrSetValue(static::STATELESS_CONTEXT_KEY_PREFIX . $id, fn () => $this->decodeStatelessIdentifier($id));
        if ($payload === null) {
            return null;
        }

        $client = Passport::client();
        $key = $client->registrationIdFor(static::STATELESS_NAMESPACE, $payload['jti']);
        if ($stored = app(PassportCache::class)->findRegistration($key)) {
            return $stored;
        }

        if (Date::createFromTimestamp($payload['iat'])->add(Passport::statelessClientsExpireIn())->isPast()) {
            return null;
        }

        // An identifier may carry attributes for columns only some applications' client models declare.
        /** @var ColumnMap $columns */
        $columns = $client::columnMap();
        $attributes = Arr::only($payload['attributes'], array_keys($columns->kinds));

        return $this->preparePublicClient($client, $key, $payload['name'], $payload['redirect_uris'], false, $attributes);
    }

    /**
     * Prepare a public registration for persistence on first approval.
     *
     * @param string[] $redirectUris
     * @param array<string, mixed> $attributes
     */
    private function preparePublicClient(Client $client, string $key, string $name, array $redirectUris, bool $revoked, array $attributes = []): Client
    {
        // The registration is stored on first approval, which is when it gets its key.
        unset($client->id, $attributes['id']);

        return $client->forceFill([...$attributes, ...$this->publicClientAttributes($key, $name, $redirectUris, $revoked)]);
    }

    /**
     * Get the values every public registration has, whatever attributes it was given.
     *
     * @param string[] $redirectUris
     * @return array<string, mixed>
     */
    private function publicClientAttributes(string $key, string $name, array $redirectUris, bool $revoked): array
    {
        return [
            'registration_id' => $key,
            'name' => $name,
            'redirect_uris' => $redirectUris,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'owner_type' => null,
            'owner_id' => null,
            'third_party' => true,
            'token_endpoint_auth_method' => null,
            'provider' => null,
            'secret' => null,
            'revoked' => $revoked,
        ];
    }

    /**
     * Decode the payload of the given stateless identifier.
     *
     * @return null|array{jti: string, name: string, redirect_uris: string[], attributes: array<string, mixed>, iat: int}
     */
    protected function decodeStatelessIdentifier(string $id): ?array
    {
        try {
            $payload = json_decode($this->encrypter()->decryptString(
                strtr(substr($id, strlen(static::STATELESS_PREFIX)), '-_', '+/')
            ), true);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($payload) || ($payload['typ'] ?? null) !== 'passport_client'
            || ! is_string($payload['jti'] ?? null) || $payload['jti'] === ''
            || ! is_string($payload['name'] ?? null) || ! is_array($payload['redirect_uris'] ?? null)
            || ! is_array($payload['attributes'] ?? null) || ! is_int($payload['iat'] ?? null)) {
            return null;
        }

        return $payload;
    }

    /**
     * Get the encrypter used for stateless client identifiers.
     */
    protected function encrypter(): StringEncrypter
    {
        return app('encrypter');
    }

    // The deprecated update() helper is omitted; update the client model directly.

    /**
     * Regenerate the client secret.
     */
    public function regenerateSecret(Client $client): void
    {
        $client->forceFill([
            'secret' => Str::random(40),
        ])->save();
    }

    // The deprecated delete() helper is omitted; use Client::revoke().
}
