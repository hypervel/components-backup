<?php

declare(strict_types=1);

namespace Hypervel\Oidc\Integrations\Tenancy\Models;

use Hypervel\Oidc\ClientSessionColumns;

class TenantClientSessionColumns extends ClientSessionColumns
{
    public string $tenant_id;
}
