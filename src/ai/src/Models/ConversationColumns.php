<?php

declare(strict_types=1);

namespace Hypervel\Ai\Models;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Columns\Uuid;

class ConversationColumns extends Columns
{
    #[PrimaryKey]
    #[Uuid]
    public string $id;

    public ?string $participant_type;

    public int|string|null $participant_id;

    public string $title;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}
