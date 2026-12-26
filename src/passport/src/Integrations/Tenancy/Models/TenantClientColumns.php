<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Models;

use Hypervel\Passport\ClientColumns;

class TenantClientColumns extends ClientColumns
{
    public string $tenant_id;
}
