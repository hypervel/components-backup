<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Models;

use Hypervel\Passport\SigningKeyColumns;

class TenantSigningKeyColumns extends SigningKeyColumns
{
    public string $tenant_id;
}
