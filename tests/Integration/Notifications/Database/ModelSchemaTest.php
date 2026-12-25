<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Notifications\Database;

use Hypervel\Notifications\DatabaseNotification;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;

class ModelSchemaTest extends DatabaseTestCase
{
    protected ?string $migration = null;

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

    public function testTheNotificationModelDeclaresTheColumnsOfTheGeneratedTable(): void
    {
        $this->artisan('make:notifications-table')->assertSuccessful();
        $files = $this->app->make('files')->glob($this->app->databasePath('migrations/*_create_notifications_table.php'));
        $this->migration = $files[0];
        $migration = require $this->migration;
        $migration->up();

        try {
            $this->artisan('model:verify-schema', ['model' => [DatabaseNotification::class]])
                ->assertSuccessful();
        } finally {
            $migration->down();
        }
    }
}
