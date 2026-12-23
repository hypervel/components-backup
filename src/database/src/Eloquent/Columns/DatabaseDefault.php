<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

/**
 * Mark a column the database fills when an insert leaves it out.
 *
 * The model reads the column back after such an insert.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class DatabaseDefault
{
}
