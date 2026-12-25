<?php

declare(strict_types=1);

namespace Hypervel\Ai\Models;

use Hypervel\Ai\AiManager;
use Hypervel\Ai\Concerns\HasConversationPartition;
use Hypervel\Container\Container;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Database\Eloquent\Relations\MorphTo;
use InvalidArgumentException;
use Override;

#[UseColumns(ConversationColumns::class)]
class Conversation extends Model
{
    use HasConversationPartition;

    // Upstream reads the table name from ai.conversations.tables. Hypervel's package tables have
    // fixed names: an application that renames one extends the model (see DIFFERENCES.md).
    protected ?string $table = 'agent_conversations';

    /**
     * Get the messages for the conversation.
     *
     * @return HasMany<ConversationMessage, $this>
     */
    public function messages(): HasMany
    {
        $this->ensureConversationRelationshipPartition();

        return $this->hasMany(
            Container::getInstance()->make(AiManager::class)->conversationMessageModel(),
            'conversation_id',
        );
    }

    /**
     * Get the participant that owns the conversation.
     *
     * @return MorphTo<Model, $this>
     */
    public function participant(): MorphTo
    {
        $this->ensureConversationRelationshipPartition();

        return $this->morphTo('participant', 'participant_type', 'participant_id');
    }

    /**
     * Get the database connection for the model.
     */
    #[Override]
    public function getConnectionName(): ?string
    {
        return parent::getConnectionName() ?? config()->nullableString('ai.conversations.connection', null);
    }

    /**
     * Resolve the participant_type discriminator to record for the participant.
     */
    public static function participantType(object $participant): string
    {
        return $participant instanceof Model
            ? $participant->getMorphClass()
            : $participant::class;
    }

    /**
     * Resolve the participant_id key to record for the participant.
     */
    public static function participantKey(object $participant): string|int
    {
        if ($participant instanceof Model) {
            return $participant->getKey();
        }

        return $participant->id ?? throw new InvalidArgumentException(
            'The conversation participant must be an Eloquent model or expose an [id] property.'
        );
    }
}
