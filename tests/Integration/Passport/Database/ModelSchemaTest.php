<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Passport\Database;

use Hypervel\Contracts\Foundation\Application;
use Hypervel\Foundation\Testing\RefreshDatabase;
use Hypervel\Passport\Oidc\ClientSession;
use Hypervel\Passport\PassportServiceProvider;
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

    public function testTheClientSessionModelDeclaresTheColumnsOfItsTable(): void
    {
        $this->artisan('model:verify-schema', ['model' => [ClientSession::class]])
            ->assertSuccessful();
    }
}
