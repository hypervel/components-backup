<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Models;

use Hypervel\Passport\AuthCodeColumns;

class TenantAuthCodeColumns extends AuthCodeColumns
{
    public string $tenant_id;
}
