<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

/**
 * Mark a string column that stores a hash of the value written to it, such as a password.
 *
 * The column is left out of the model's array and JSON forms, so a hash cannot reach a response.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class Hashed
{
}
