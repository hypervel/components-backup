<?php

declare(strict_types=1);

namespace Hypervel\Tests\Mcp\Fixtures;

use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Passport\Client;

#[UseColumns(PassportClientColumns::class)]
class PassportClient extends Client
{
}
