<?php

declare(strict_types=1);

namespace Hypervel\Tests\Mcp\Fixtures;

use Hypervel\Database\Eloquent\Attributes\UseColumns;

#[UseColumns(PassportClientWithDefaultScopesColumns::class)]
class PassportClientWithDefaultScopes extends PassportClient
{
}
