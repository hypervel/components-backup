<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

/**
 * Mark a column that fill() and the methods built on it may assign.
 *
 * On a model method that returns an Attribute with a setter, it marks a name that is not a column.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD)]
class Fillable
{
}
