<?php

declare(strict_types=1);

namespace Hypervel\Tenancy\Models;

use Hypervel\Notifications\DatabaseNotificationColumns;

class TenantNotificationColumns extends DatabaseNotificationColumns
{
    public string $tenant_id;
}
