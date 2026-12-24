<?php

declare(strict_types=1);

namespace Hypervel\Tests\Wayfinder\Fixtures\Controllers;

use Hypervel\Tests\Wayfinder\Fixtures\Enums\UserRole;

class TypedParameterController
{
    public function active(bool $user): void
    {
    }

    public function price(string $user): void
    {
    }

    public function reference(int|string $user): void
    {
    }

    public function role(UserRole $role): void
    {
    }

    public function show(int $user): void
    {
    }

    public function optional(?int $user = null, ?string $filter = null): void
    {
    }
}
