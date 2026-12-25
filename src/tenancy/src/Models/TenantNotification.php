<?php

declare(strict_types=1);

namespace Hypervel\Tenancy\Models;

use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Attributes\UseEloquentBuilder;
use Hypervel\Notifications\DatabaseNotification;
use Hypervel\Tenancy\Concerns\TenantScoped;
use Hypervel\Tenancy\Models\Builders\TenantNotificationBuilder;

#[UseColumns(TenantNotificationColumns::class)]
#[UseEloquentBuilder(TenantNotificationBuilder::class)]
class TenantNotification extends DatabaseNotification
{
    use TenantScoped;
}
