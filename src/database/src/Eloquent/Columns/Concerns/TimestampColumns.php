<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns\Concerns;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;

/**
 * The columns the schema builder's timestamps() method creates.
 */
trait TimestampColumns
{
    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}
