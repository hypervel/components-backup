<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

/**
 * Mark the column that is the model's key.
 *
 * An int key is numbered by the database unless incrementing is false. A string key never is.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class PrimaryKey
{
    /**
     * Create a new attribute instance.
     */
    public function __construct(public ?bool $incrementing = null)
    {
    }
}
