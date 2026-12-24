<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns\Concerns;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns\DeletedAt;

/**
 * The column the schema builder's softDeletes() method creates.
 */
trait SoftDeleteColumns
{
    #[DeletedAt]
    public ?CarbonImmutable $deleted_at;
}
