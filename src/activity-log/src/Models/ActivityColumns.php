<?php

declare(strict_types=1);

namespace Hypervel\ActivityLog\Models;

use Carbon\CarbonImmutable;
use Hypervel\ActivityLog\Models\Concerns\SharedActivityColumns;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;

class ActivityColumns extends Columns
{
    use SharedActivityColumns;

    #[PrimaryKey]
    public int $id;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}
