<?php

declare(strict_types=1);

namespace Hypervel\Ai\Models;

use Carbon\CarbonImmutable;
use Hypervel\Ai\Enums\MessageStatus;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\DatabaseDefault;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Columns\Uuid;

class ConversationMessageColumns extends Columns
{
    #[PrimaryKey]
    #[Uuid]
    public string $id;

    public string $conversation_id;

    public ?string $participant_type;

    public int|string|null $participant_id;

    public string $agent;

    public string $role;

    public string $content;

    /** @var array<array-key, array<string, mixed>> */
    public array $attachments;

    /** @var list<array<string, mixed>> */
    public array $steps;

    /** @var array<string, mixed> */
    public array $usage;

    /** @var array<string, mixed> */
    public array $meta;

    public MessageStatus $status;

    public ?string $approval_claim;

    #[DatabaseDefault]
    public bool $has_replay_blocks;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}
