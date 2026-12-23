<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

/**
 * Mark a column the database sets on every write, such as a generated column.
 *
 * The model reads the column back after each insert and update.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class DatabaseGenerated
{
}
