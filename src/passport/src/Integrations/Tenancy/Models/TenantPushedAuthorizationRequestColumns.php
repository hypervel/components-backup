<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Models;

use Hypervel\Passport\PushedAuthorizationRequestColumns;

class TenantPushedAuthorizationRequestColumns extends PushedAuthorizationRequestColumns
{
    public string $tenant_id;
}
