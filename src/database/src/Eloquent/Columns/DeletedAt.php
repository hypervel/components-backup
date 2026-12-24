<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

/**
 * Mark the column that holds the time a soft deleted row was deleted.
 *
 * A model that uses soft deletes marks exactly one column with it.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class DeletedAt
{
}
