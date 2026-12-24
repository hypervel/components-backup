<?php

declare(strict_types=1);

namespace Hypervel\Tests\Wayfinder\Fixtures\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Member = 'member';
}
