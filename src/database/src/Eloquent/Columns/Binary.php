<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

/**
 * Mark a string column that holds bytes, such as a digest, and is stored in a binary column.
 *
 * The column is left out of the model's array and JSON forms, which cannot carry bytes.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class Binary
{
}
