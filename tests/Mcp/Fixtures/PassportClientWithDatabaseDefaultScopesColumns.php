<?php

declare(strict_types=1);

namespace Hypervel\Tests\Mcp\Fixtures;

use Hypervel\Database\Eloquent\Columns\DatabaseDefault;

class PassportClientWithDatabaseDefaultScopesColumns extends PassportClientColumns
{
    #[DatabaseDefault]
    public ?array $scopes;
}
