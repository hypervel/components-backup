<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

/**
 * Mark a column whose value is encrypted in the database.
 *
 * The property keeps the type the application reads and writes: a string, an array, a collection or an array object.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class Encrypted
{
}
