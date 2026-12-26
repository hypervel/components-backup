<?php

declare(strict_types=1);

namespace Hypervel\Tests\Mcp\Fixtures;

use Hypervel\Passport\ClientColumns;

class PassportClientColumns extends ClientColumns
{
    public ?string $logo_uri;

    public ?string $client_uri;
}
