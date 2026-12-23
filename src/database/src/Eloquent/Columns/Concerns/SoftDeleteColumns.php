<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns\Concerns;

use Carbon\CarbonImmutable;

/**
 * The column the schema builder's softDeletes() method creates.
 */
trait SoftDeleteColumns
{
    public ?CarbonImmutable $deleted_at;
}
