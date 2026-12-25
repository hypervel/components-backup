<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Ai\Database\MySql;

use Hypervel\Contracts\Foundation\Application;
use Hypervel\DomainParser\DomainParserServiceProvider;
use Hypervel\Support\Facades\Schema;
use Hypervel\Tenancy\TenancyServiceProvider;
use Hypervel\Testbench\Attributes\RequiresDatabase;
use Hypervel\Tests\Ai\TestCase;

use function array_column;
use function array_unique;
use function dirname;
use function getenv;
use function strlen;

#[RequiresDatabase('mysql')]
class ConversationMigrationTest extends TestCase
{
    private const string PREFIX = 'customer_support_archive_2026_';

    /**
     * Give the configured integration connection a long prefix that index names include.
     */
    protected function defineEnvironment(Application $app): void
    {
        $connection = getenv('DB_CONNECTION') ?: 'testing';

        $app->make('config')->set([
            'database.default' => $connection,
            "database.connections.{$connection}.prefix" => self::PREFIX,
            "database.connections.{$connection}.prefix_indexes" => true,
        ]);
    }

    /**
     * Run the migration explicitly so it can be rolled back even after a failure.
     */
    protected function defineDatabaseMigrations(): void
    {
    }

    public function testMigrationBoundsIndexAndForeignKeyNamesForALongPrefix(): void
    {
        $migration = require dirname(__DIR__, 5) . '/src/ai/database/migrations/2026_01_11_000001_create_agent_conversations_table.php';
        $conversationsTable = 'agent_conversations';
        $messagesTable = 'agent_conversation_messages';

        try {
            $migration->up();

            $names = [];

            foreach ([$conversationsTable, $messagesTable] as $table) {
                foreach (Schema::getIndexes($table) as $index) {
                    if (! $index['primary']) {
                        $this->assertLessThanOrEqual(63, strlen($index['name']));
                        $names[] = $index['name'];
                    }
                }
            }

            $this->assertCount(5, array_unique($names));
            $foreignKeys = Schema::getForeignKeys($messagesTable);
            $this->assertCount(1, $foreignKeys);
            $this->assertLessThanOrEqual(63, strlen($foreignKeys[0]['name']));
            $this->assertSame(self::PREFIX . $conversationsTable, $foreignKeys[0]['foreign_table']);
        } finally {
            $migration->down();
        }

        $this->assertFalse(Schema::hasTable($messagesTable));
        $this->assertFalse(Schema::hasTable($conversationsTable));
    }

    public function testTenantMigrationBoundsIndexAndForeignKeyNamesForALongPrefix(): void
    {
        config()->set('tenancy', require dirname(__DIR__, 5) . '/src/tenancy/config/tenancy.php');
        config()->set([
            'tenancy.cache.store' => 'array',
            'tenancy.data_operations.lock_store' => 'database',
            'tenancy.redis.purge_connections' => [],
        ]);

        $this->app->register(DomainParserServiceProvider::class);
        $this->app->register(TenancyServiceProvider::class);

        $tenantsMigration = require dirname(__DIR__, 5) . '/src/tenancy/database/migrations/0000_00_00_000000_create_tenants_table.php';
        $migration = require dirname(__DIR__, 5) . '/src/ai/database/migrations/2026_01_11_000001_create_agent_conversations_table.php';
        $conversationsTable = 'agent_conversations';
        $messagesTable = 'agent_conversation_messages';
        $createdTenantsTable = ! Schema::hasTable('tenants');

        try {
            if ($createdTenantsTable) {
                $tenantsMigration->up();
            }

            $migration->up();

            $names = [];

            foreach ([$conversationsTable, $messagesTable] as $table) {
                foreach (Schema::getIndexes($table) as $index) {
                    if (! $index['primary']) {
                        $this->assertLessThanOrEqual(63, strlen($index['name']));
                        $names[] = $index['name'];
                    }
                }
            }

            $this->assertCount(6, array_unique($names));

            $conversationForeignKeys = Schema::getForeignKeys($conversationsTable);
            $this->assertCount(1, $conversationForeignKeys);
            $this->assertLessThanOrEqual(63, strlen($conversationForeignKeys[0]['name']));
            $this->assertSame(self::PREFIX . 'tenants', $conversationForeignKeys[0]['foreign_table']);

            $messageForeignKeys = Schema::getForeignKeys($messagesTable);
            $this->assertCount(2, $messageForeignKeys);

            foreach ($messageForeignKeys as $foreignKey) {
                $this->assertLessThanOrEqual(63, strlen($foreignKey['name']));
            }

            $foreignTables = array_column($messageForeignKeys, 'foreign_table');
            $this->assertContains(self::PREFIX . 'tenants', $foreignTables);
            $this->assertContains(self::PREFIX . $conversationsTable, $foreignTables);
        } finally {
            $migration->down();

            if ($createdTenantsTable) {
                $tenantsMigration->down();
            }
        }

        $this->assertFalse(Schema::hasTable($messagesTable));
        $this->assertFalse(Schema::hasTable($conversationsTable));
    }
}
