<?php

declare(strict_types=1);

namespace Hypervel\Saloon\Integrations\Tenancy\Models;

use Hypervel\Saloon\OAuthAccountColumns;

class TenantOAuthAccountColumns extends OAuthAccountColumns
{
    public string $tenant_id;
}
