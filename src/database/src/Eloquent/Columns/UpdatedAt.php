<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

/**
 * Mark the column that holds the time the row was last updated.
 *
 * A model has timestamps when its columns class marks a column with this or with CreatedAt.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class UpdatedAt
{
}
