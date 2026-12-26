<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Models;

use Hypervel\Passport\ConsentColumns;

class TenantConsentColumns extends ConsentColumns
{
    public string $tenant_id;
}
