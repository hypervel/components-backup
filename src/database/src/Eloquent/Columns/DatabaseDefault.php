<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

/**
 * Mark a column the database fills, when an insert leaves it out, with a value only it can work out.
 *
 * The model reads the column back after such an insert, which is a second query on a database
 * without RETURNING. A constant default is the property's own default, which costs no read:
 * `public int $votes = 0;`.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class DatabaseDefault
{
}
