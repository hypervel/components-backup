<?php

declare(strict_types=1);

use Hypervel\Ai\Migrations\AiMigration;
use Hypervel\Container\Container;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Support\Facades\Schema;
use Hypervel\Tenancy\TenancyManager;

return new class extends AiMigration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $usesTenancy = Container::getInstance()->bound(TenancyManager::class);
        $tenantColumns = $usesTenancy ? ['tenant_id'] : [];
        $connection = Schema::getConnection();
        $prefix = $connection->getConfig('prefix_indexes') ? $connection->getTablePrefix() : '';
        $indexName = static function (string $name) use ($prefix): string {
            $name = str_replace('-', '_', strtolower($prefix . $name));

            // PostgreSQL limits identifiers to 63 bytes; retain readable names when they fit.
            return strlen($name) <= 63
                ? $name
                : mb_strcut($name, 0, 30, 'UTF-8') . '_' . hash('xxh128', $name);
        };

        Schema::create('agent_conversations', function (Blueprint $table) use ($usesTenancy, $tenantColumns, $indexName): void {
            $table->uuid('id')->primary();

            if ($usesTenancy) {
                $table->foreignUuid('tenant_id')
                    ->constrained('tenants', indexName: $indexName('agent_conversations_tenant_id_foreign'))
                    ->restrictOnDelete();
            }

            $table->string('participant_type')->nullable();
            $table->morphKey('participant_id')->nullable();
            $table->string('title');
            $table->timestamps();

            if ($usesTenancy) {
                $table->tenantUnique('id', $indexName('agent_conversations_tenant_id_unique'));
            }

            $table->index([...$tenantColumns, 'participant_type', 'participant_id', 'updated_at'], $indexName('agent_conversations_participant_index'));
        });

        Schema::create('agent_conversation_messages', function (Blueprint $table) use ($usesTenancy, $tenantColumns, $indexName): void {
            $table->uuid('id')->primary();

            if ($usesTenancy) {
                $table->foreignUuid('tenant_id')
                    ->constrained('tenants', indexName: $indexName('agent_conversation_messages_tenant_id_foreign'))
                    ->restrictOnDelete();
                $table->foreignUuid('conversation_id');
                $table->sameTenantForeign(
                    'agent_conversations',
                    'conversation_id',
                    name: $indexName('agent_conversation_messages_conversation_id_foreign'),
                )->cascadeOnDelete();
            } else {
                $table->foreignUuid('conversation_id')
                    ->constrained('agent_conversations', indexName: $indexName('agent_conversation_messages_conversation_id_foreign'))
                    ->cascadeOnDelete();
            }

            $table->string('participant_type')->nullable();
            $table->morphKey('participant_id')->nullable();
            $table->string('agent');
            $table->string('role');
            $table->longText('content');
            // Keep opaque JSON unchanged, including key order and escaped NUL characters.
            $table->longText('attachments');
            $table->longText('steps');
            $table->longText('usage');
            $table->longText('meta');
            $table->string('status');
            $table->uuid('approval_claim')->nullable();
            $table->boolean('has_replay_blocks')->default(false);
            $table->timestamps();

            $table->index([...$tenantColumns, 'conversation_id', 'id'], $indexName('agent_conversation_messages_conversation_index'));
            $table->index([...$tenantColumns, 'participant_type', 'participant_id', 'agent', 'id'], $indexName('agent_conversation_messages_participant_index'));
            $table->index([...$tenantColumns, 'conversation_id', 'status', 'id'], $indexName('agent_conversation_messages_status_index'));
            $table->index([...$tenantColumns, 'conversation_id', 'has_replay_blocks', 'id'], $indexName('agent_conversation_messages_replay_index'));
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agent_conversation_messages');
        Schema::dropIfExists('agent_conversations');
    }
};
