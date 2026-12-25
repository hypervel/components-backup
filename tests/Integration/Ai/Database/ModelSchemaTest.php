<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Ai\Database;

use Hypervel\Ai\Models\Conversation;
use Hypervel\Ai\Models\ConversationMessage;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;

use function dirname;

class ModelSchemaTest extends DatabaseTestCase
{
    public function testTheConversationModelsDeclareTheColumnsOfTheirTables(): void
    {
        $migration = require dirname(__DIR__, 4) . '/src/ai/database/migrations/2026_01_11_000001_create_agent_conversations_table.php';
        $migration->up();

        try {
            $this->artisan('model:verify-schema', ['model' => [Conversation::class, ConversationMessage::class]])
                ->assertSuccessful();
        } finally {
            $migration->down();
        }
    }
}
