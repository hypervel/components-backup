<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

#[Attribute(Attribute::TARGET_PROPERTY)]
class Decimal
{
    /**
     * Create a new attribute instance.
     */
    public function __construct(public int $scale)
    {
    }
}
