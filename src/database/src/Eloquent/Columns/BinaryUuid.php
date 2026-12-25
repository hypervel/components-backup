<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

/**
 * Mark a string column that holds a UUID as text and is stored as its 16 bytes.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class BinaryUuid
{
}
