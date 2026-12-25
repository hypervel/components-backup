<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Saloon\Database;

use Hypervel\Contracts\Foundation\Application as ApplicationContract;
use Hypervel\Saloon\OAuthAccount;
use Hypervel\Saloon\SaloonServiceProvider;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;

class ModelSchemaTest extends DatabaseTestCase
{
    protected ?string $migration = null;

    /**
     * Get the package providers.
     */
    protected function getPackageProviders(ApplicationContract $app): array
    {
        return [SaloonServiceProvider::class];
    }

    /**
     * Remove the generated migration.
     */
    protected function tearDown(): void
    {
        try {
            if ($this->migration !== null) {
                $this->app->make('files')->delete($this->migration);
            }
        } finally {
            parent::tearDown();
        }
    }

    public function testTheAccountModelDeclaresTheColumnsOfTheGeneratedTable(): void
    {
        $this->artisan('make:oauth-accounts-table')->assertSuccessful();
        $files = $this->app->make('files')->glob($this->app->databasePath('migrations/*_create_oauth_accounts_table.php'));
        $this->migration = $files[0];
        $migration = require $this->migration;
        $migration->up();

        try {
            $this->artisan('model:verify-schema', ['model' => [OAuthAccount::class]])
                ->assertSuccessful();
        } finally {
            $migration->down();
        }
    }
}
