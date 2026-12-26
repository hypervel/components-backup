<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Models;

use Hypervel\Passport\RefreshTokenFamilyColumns;

class TenantRefreshTokenFamilyColumns extends RefreshTokenFamilyColumns
{
    public string $tenant_id;
}
