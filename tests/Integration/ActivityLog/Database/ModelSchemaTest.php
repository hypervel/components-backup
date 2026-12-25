<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\ActivityLog\Database;

use Hypervel\ActivityLog\Models\Activity;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;

use function dirname;

class ModelSchemaTest extends DatabaseTestCase
{
    public function testTheActivityModelDeclaresTheColumnsOfItsTable(): void
    {
        $migration = require dirname(__DIR__, 4) . '/src/activity-log/database/publish/2026_08_04_000000_create_activity_log_table.php';
        $migration->up();

        try {
            $this->artisan('model:verify-schema', ['model' => [Activity::class]])
                ->assertSuccessful();
        } finally {
            $migration->down();
        }
    }
}
