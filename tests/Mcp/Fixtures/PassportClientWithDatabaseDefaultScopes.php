<?php

declare(strict_types=1);

namespace Hypervel\Tests\Mcp\Fixtures;

use Hypervel\Database\Eloquent\Attributes\UseColumns;

#[UseColumns(PassportClientWithDatabaseDefaultScopesColumns::class)]
class PassportClientWithDatabaseDefaultScopes extends PassportClient
{
}
