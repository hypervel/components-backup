<?php

declare(strict_types=1);

namespace Hypervel\Tests\Passport\Oidc\Fixtures;

use Hypervel\Contracts\Config\Repository;
use Hypervel\Contracts\Foundation\Application;
use Hypervel\Foundation\Testing\RefreshDatabase;
use Hypervel\Passport\Passport;
use Hypervel\Passport\PassportServiceProvider;
use Hypervel\Testbench\Concerns\WithHypervelMigrations;
use Hypervel\Testbench\TestCase;
use ReflectionClass;

use function dirname;

abstract class FeatureTestCase extends TestCase
{
    use RefreshDatabase;
    use WithHypervelMigrations;

    /**
     * Register Passport, which brings its OpenID Connect wiring with it.
     */
    protected function getPackageProviders(Application $app): array
    {
        return [PassportServiceProvider::class];
    }

    /**
     * Enable OpenID Connect on a configured Passport issuer.
     */
    protected function defineEnvironment(Application $app): void
    {
        $key = SigningKey::get();
        $app->make(Repository::class)->set([
            'auth.providers.users.model' => User::class,
            'database.default' => 'testing',
            'passport.oidc.enabled' => true,
            'passport.issuer' => 'https://issuer.example',
            'passport.private_key' => $key->contents(),
            'passport.public_key' => $key->getPublicKey(),
        ]);
        Passport::authorizationView(static fn (array $parameters): array => $parameters);
        Passport::deviceAuthorizationView(static fn (array $parameters): array => $parameters);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(dirname((new ReflectionClass(Passport::class))->getFileName(), 2) . '/database/migrations');
    }
}
