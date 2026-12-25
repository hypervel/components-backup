<?php

declare(strict_types=1);

namespace Hypervel\Notifications\Concerns;

use Hypervel\Database\Eloquent\Builder;

/**
 * @phpstan-require-extends Builder
 */
trait QueriesReadState
{
    /**
     * Only include read notifications.
     *
     * @return $this
     */
    public function read(): static
    {
        return $this->whereNotNull('read_at');
    }

    /**
     * Only include unread notifications.
     *
     * @return $this
     */
    public function unread(): static
    {
        return $this->whereNull('read_at');
    }
}
