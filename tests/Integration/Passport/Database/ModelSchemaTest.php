<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Passport\Database;

use Hypervel\Contracts\Foundation\Application;
use Hypervel\Foundation\Testing\RefreshDatabase;
use Hypervel\Passport\AuthCode;
use Hypervel\Passport\Client;
use Hypervel\Passport\Consent;
use Hypervel\Passport\DeviceCode;
use Hypervel\Passport\Oidc\ClientSession;
use Hypervel\Passport\PassportServiceProvider;
use Hypervel\Passport\PushedAuthorizationRequest;
use Hypervel\Passport\RefreshToken;
use Hypervel\Passport\RefreshTokenFamily;
use Hypervel\Passport\SigningKey;
use Hypervel\Passport\Token;
use Hypervel\Testbench\TestCase;

use function dirname;

class ModelSchemaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Load Passport's credential services.
     */
    protected function getPackageProviders(Application $app): array
    {
        return [PassportServiceProvider::class];
    }

    /**
     * Install the credential schema.
     */
    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(dirname(__DIR__, 4) . '/src/passport/database/migrations');
    }

    public function testTheModelsDeclareTheColumnsOfTheirTables(): void
    {
        $this->artisan('model:verify-schema', ['model' => [
            AuthCode::class,
            Client::class,
            ClientSession::class,
            Consent::class,
            DeviceCode::class,
            PushedAuthorizationRequest::class,
            RefreshToken::class,
            RefreshTokenFamily::class,
            SigningKey::class,
            Token::class,
        ]])->assertSuccessful();
    }
}
