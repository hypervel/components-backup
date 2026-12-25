<?php

declare(strict_types=1);

namespace Hypervel\Tenancy\Models\Builders;

use Hypervel\Notifications\Concerns\QueriesReadState;
use Hypervel\Tenancy\Models\TenantNotification;

/**
 * @template TModel of TenantNotification
 * @extends TenantEloquentBuilder<TModel>
 */
class TenantNotificationBuilder extends TenantEloquentBuilder
{
    use QueriesReadState;
}
