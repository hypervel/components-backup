<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

/**
 * Mark the column that holds the time the row was created.
 *
 * A model has timestamps when its columns class marks a column with this or with UpdatedAt.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class CreatedAt
{
}
