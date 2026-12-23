<?php

declare(strict_types=1);

namespace Hypervel\Sanctum\Integrations\Tenancy;

use Hypervel\Sanctum\PersonalAccessTokenColumns;

class TenantPersonalAccessTokenColumns extends PersonalAccessTokenColumns
{
    public string $tenant_id;
}
