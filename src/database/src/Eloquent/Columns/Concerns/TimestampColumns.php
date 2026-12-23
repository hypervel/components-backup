<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns\Concerns;

use Carbon\CarbonImmutable;

/**
 * The columns the schema builder's timestamps() method creates.
 */
trait TimestampColumns
{
    public ?CarbonImmutable $created_at;

    public ?CarbonImmutable $updated_at;
}
