<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

/**
 * Mark a string column that receives a UUID when a new row is stored without one.
 *
 * The UUID is version 7, which sorts by creation time, unless version 4 is asked for.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class Uuid
{
    /**
     * Create a new attribute instance.
     */
    public function __construct(public int $version = 7)
    {
    }
}
