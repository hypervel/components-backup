<?php

declare(strict_types=1);

namespace Hypervel\ActivityLog\Integrations\Tenancy\Models;

use Hypervel\ActivityLog\Models\Activity;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Tenancy\Concerns\TenantScoped;

/**
 * The activity model for a tenant-owned activity table: a UUID key and the owning tenant.
 */
#[UseColumns(TenantActivityColumns::class)]
class TenantActivity extends Activity
{
    use TenantScoped;
}
