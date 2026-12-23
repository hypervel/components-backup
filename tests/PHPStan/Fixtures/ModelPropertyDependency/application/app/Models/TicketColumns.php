<?php

declare(strict_types=1);

namespace ModelPropertyDependency\Models;

use Hypervel\Database\Eloquent\Columns as EloquentColumns;

class TicketColumns extends EloquentColumns
{
    public int $id;

    public string $subject;
}
