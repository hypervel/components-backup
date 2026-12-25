<?php

declare(strict_types=1);

namespace Hypervel\Tests\Passport\Oidc\Tenancy;

use Hypervel\Contracts\Foundation\Application;
use Hypervel\Passport\Oidc\Oidc;
use Hypervel\Passport\Passport;
use Hypervel\Tests\Passport\Oidc\Tenancy\Fixtures\User;
use Hypervel\Tests\Passport\Tenancy\PassportTestCase;

abstract class OidcTestCase extends PassportTestCase
{
    protected bool $sharedClients = true;

    /**
     * Configure OIDC tenancy defaults and test views.
     */
    protected function defineEnvironment(Application $app): void
    {
        parent::defineEnvironment($app);
        $app->make('config')->set([
            'auth.providers.users.model' => User::class,
            'passport.oidc.enabled' => true,
            'passport.issuer' => 'https://issuer.example',
            'passport.tenancy.clients' => $this->sharedClients ? 'shared' : 'tenant',
            'tenancy.urls.origin_role' => null,
        ]);
        Passport::authorizationView(static fn (array $parameters): array => $parameters);
        Oidc::logoutView(static fn (): string => 'Confirm logout');
    }
}
