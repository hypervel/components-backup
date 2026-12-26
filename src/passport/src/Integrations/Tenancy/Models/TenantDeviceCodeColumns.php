<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Models;

use Hypervel\Passport\DeviceCodeColumns;

class TenantDeviceCodeColumns extends DeviceCodeColumns
{
    public string $tenant_id;
}
