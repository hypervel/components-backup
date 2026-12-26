<?php

declare(strict_types=1);

namespace Hypervel\Tests\Mcp\Fixtures;

use Hypervel\Passport\ClientColumns;

class WebsitePassportClientColumns extends ClientColumns
{
    public ?string $client_uri;
}
