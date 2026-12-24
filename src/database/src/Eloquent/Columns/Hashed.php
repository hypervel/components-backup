<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

/**
 * Mark a string column that stores a hash of the value written to it, such as a password.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class Hashed
{
}
