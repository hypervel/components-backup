<?php

declare(strict_types=1);

namespace Hypervel\Tests\Wayfinder\Fixtures\Controllers;

class OptionalController
{
    public function root(): void
    {
    }

    public function optional(): void
    {
    }

    public function manyOptional(): void
    {
    }

    public function requiredWithOptional(mixed $required, mixed $one = null, mixed $two = null): void
    {
    }
}
