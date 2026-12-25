<?php

declare(strict_types=1);

namespace Hypervel\Ai\Concerns;

use Hypervel\Ai\AiManager;
use Hypervel\Ai\Models\Conversation;
use Hypervel\Container\Container;
use Hypervel\Database\Eloquent\Relations\MorphMany;

trait HasConversations
{
    /**
     * Get the conversations for the model.
     *
     * @return MorphMany<Conversation, $this>
     */
    public function conversations(): MorphMany
    {
        return $this->morphMany(
            Container::getInstance()->make(AiManager::class)->conversationModel(),
            'participant_type',
            'participant_id',
        );
    }
}
