<?php

declare(strict_types=1);

namespace Hypervel\ActivityLog\Integrations\Tenancy\Models;

use Carbon\CarbonImmutable;
use Hypervel\ActivityLog\Models\Concerns\SharedActivityColumns;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Columns\Uuid;

class TenantActivityColumns extends Columns
{
    use SharedActivityColumns;

    #[PrimaryKey]
    #[Uuid]
    public string $id;

    public string $tenant_id;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}
