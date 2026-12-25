<?php

declare(strict_types=1);

namespace Hypervel\Notifications;

use Hypervel\Database\Eloquent\Builder;
use Hypervel\Notifications\Concerns\QueriesReadState;

/**
 * @template TModel of DatabaseNotification
 * @extends Builder<TModel>
 */
class DatabaseNotificationBuilder extends Builder
{
    use QueriesReadState;
}
