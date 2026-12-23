<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use Attribute;

use function array_values;

#[Attribute(Attribute::TARGET_PROPERTY)]
class Cast
{
    /**
     * The arguments passed to the cast.
     *
     * @var list<int|string>
     */
    public array $arguments;

    /**
     * Create a new attribute instance.
     */
    public function __construct(public string $type, int|string ...$arguments)
    {
        $this->arguments = array_values($arguments);
    }
}
