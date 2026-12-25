<?php

declare(strict_types=1);

use Hypervel\Ai\Migrations\AiMigration;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Database\Schema\Builder;
use Hypervel\Support\Facades\Schema;

return new class extends AiMigration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('agent_conversations', function (Blueprint $table): void {
            $table->uuid('account_id');
            $table->uuid('id')->primary();
            $table->string('participant_type')->nullable();
            match (Builder::$defaultMorphKeyType) {
                'uuid' => $table->uuid('participant_id')->nullable(),
                'ulid' => $table->ulid('participant_id')->nullable(),
                default => $table->unsignedBigInteger('participant_id')->nullable(),
            };
            $table->string('title');
            $table->timestamps();

            $table->unique(['account_id', 'id']);
            $table->index(['account_id', 'participant_type', 'participant_id', 'updated_at'], 'participant_updated_at_index');
        });

        Schema::create('agent_conversation_messages', function (Blueprint $table): void {
            $table->uuid('account_id');
            $table->uuid('id')->primary();
            $table->uuid('conversation_id');
            $table->foreign(['account_id', 'conversation_id'])
                ->references(['account_id', 'id'])
                ->on('agent_conversations')
                ->cascadeOnDelete();
            $table->string('participant_type')->nullable();
            match (Builder::$defaultMorphKeyType) {
                'uuid' => $table->uuid('participant_id')->nullable(),
                'ulid' => $table->ulid('participant_id')->nullable(),
                default => $table->unsignedBigInteger('participant_id')->nullable(),
            };
            $table->string('agent');
            $table->string('role');
            $table->longText('content');
            $table->longText('attachments');
            $table->longText('steps');
            $table->longText('usage');
            $table->longText('meta');
            $table->string('status');
            $table->uuid('approval_claim')->nullable();
            $table->boolean('has_replay_blocks')->default(false);
            $table->timestamps();

            $table->index(['account_id', 'conversation_id', 'id'], 'conversation_messages_index');
            $table->index(['account_id', 'participant_type', 'participant_id', 'agent', 'id'], 'participant_index');
            $table->index(['account_id', 'conversation_id', 'status', 'id'], 'conversation_status_index');
            $table->index(['account_id', 'conversation_id', 'has_replay_blocks', 'id'], 'conversation_replay_index');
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
