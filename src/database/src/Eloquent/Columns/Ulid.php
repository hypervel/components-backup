<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

/**
 * Mark a string column that receives a ULID when a new row is stored without one.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class Ulid
{
}
