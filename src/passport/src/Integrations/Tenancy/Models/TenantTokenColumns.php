<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Models;

use Hypervel\Passport\TokenColumns;

class TenantTokenColumns extends TokenColumns
{
    public string $tenant_id;
}
