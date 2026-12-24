<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

/**
 * Mark a column that is left out when the model is converted to an array or JSON.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class Hidden
{
}
