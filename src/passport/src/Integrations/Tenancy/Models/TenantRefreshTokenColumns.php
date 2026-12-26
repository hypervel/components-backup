<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Models;

use Hypervel\Passport\RefreshTokenColumns;

class TenantRefreshTokenColumns extends RefreshTokenColumns
{
    public string $tenant_id;
}
