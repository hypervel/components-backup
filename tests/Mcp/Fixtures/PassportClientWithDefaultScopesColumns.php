<?php

declare(strict_types=1);

namespace Hypervel\Tests\Mcp\Fixtures;

class PassportClientWithDefaultScopesColumns extends PassportClientColumns
{
    public ?array $scopes = [];
}
