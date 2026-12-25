<?php

declare(strict_types=1);

namespace Hypervel\Passport\Oidc\Integrations\Tenancy\Models;

use Hypervel\Passport\Oidc\ClientSessionColumns;

class TenantClientSessionColumns extends ClientSessionColumns
{
    public string $tenant_id;
}
