<?php

declare(strict_types=1);

namespace Hypervel\Tests\Mcp\Fixtures;

use Hypervel\Contracts\Auth\Authenticatable;
use Hypervel\Passport\Client;
use Hypervel\Passport\Passport;

class PassportClientRepository
{
    /**
     * Store a client with a predictable identifier for registration tests.
     */
    public function createAuthorizationCodeGrantClient(string $name, array $redirectUris, bool $confidential = true, ?Authenticatable $user = null, bool $enableDeviceFlow = false): Client
    {
        $client = Passport::client()->newQuery()->forceCreate([
            'id' => '0198a7a4-6c5e-7d2a-9f3b-1c2d3e4f5a6c',
            'name' => $name,
            'grant_types' => ['authorization_code'],
            'redirect_uris' => $redirectUris,
        ]);
        $client->plainSecret = $confidential ? 'test-secret' : null;

        return $client;
    }
}
