<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Attributes;

use Attribute;
use Hypervel\Database\Eloquent\Columns;

#[Attribute(Attribute::TARGET_CLASS)]
class UseColumns
{
    /**
     * Create a new attribute instance.
     *
     * @param class-string<Columns> $class
     */
    public function __construct(public string $class)
    {
    }
}
