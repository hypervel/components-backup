<?php

declare(strict_types=1);

namespace Hypervel\Ai\Models;

use Hypervel\Ai\AiManager;
use Hypervel\Ai\Approvals\PendingApproval;
use Hypervel\Ai\Concerns\HasConversationPartition;
use Hypervel\Ai\Enums\MessageStatus;
use Hypervel\Container\Container;
use Hypervel\Database\Eloquent\Attributes\Appended;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Casts\Attribute;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Support\Arr;
use Override;

use function array_column;
use function array_filter;
use function array_map;
use function array_merge;
use function array_values;

#[UseColumns(ConversationMessageColumns::class)]
class ConversationMessage extends Model
{
    use HasConversationPartition;

    // Upstream reads the table name from ai.conversations.tables. Hypervel's package tables have
    // fixed names: an application that renames one extends the model (see DIFFERENCES.md).
    protected ?string $table = 'agent_conversation_messages';

    /**
     * The tool calls made across every step of the turn, in step order.
     *
     * @return Attribute<list<array<string, mixed>>, never>
     */
    #[Appended]
    protected function toolCalls(): Attribute
    {
        return Attribute::get(fn (): array => array_merge(...array_column($this->steps, 'tool_calls')));
    }

    /**
     * The provider-hosted tool calls made across every step of the turn, in step order.
     *
     * @return Attribute<list<array<string, mixed>>, never>
     */
    #[Appended]
    protected function providerToolCalls(): Attribute
    {
        return Attribute::get(fn (): array => array_merge(...array_column($this->steps, 'provider_tool_calls')));
    }

    /**
     * The tool results recorded across every step of the turn, in step order.
     *
     * @return Attribute<list<array<string, mixed>>, never>
     */
    #[Appended]
    protected function toolResults(): Attribute
    {
        return Attribute::get(fn (): array => array_values(array_map(
            fn (array $toolCall): array => Arr::only($toolCall, ['id', 'name', 'arguments', 'result', 'result_id', 'denied', 'failed', 'data']),
            array_filter($this->tool_calls, PendingApproval::isAnswered(...)),
        )));
    }

    /**
     * Determine whether this turn can still accept tool approval decisions.
     */
    public function canResumeApprovals(): bool
    {
        return $this->status === MessageStatus::Paused && $this->approval_claim === null;
    }

    /**
     * Get the conversation that owns the message.
     *
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        $this->ensureConversationRelationshipPartition();

        return $this->belongsTo(
            Container::getInstance()->make(AiManager::class)->conversationModel(),
            'conversation_id',
        );
    }

    /**
     * Get the database connection for the model.
     */
    #[Override]
    public function getConnectionName(): ?string
    {
        return parent::getConnectionName() ?? config()->nullableString('ai.conversations.connection', null);
    }
}
