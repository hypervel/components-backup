<?php

declare(strict_types=1);

namespace ModelPropertyDependency\Models;

use Hypervel\Database\Eloquent\Columns as EloquentColumns;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;

class TicketColumns extends EloquentColumns
{
    #[PrimaryKey]
    public int $id;

    public string $subject;
}
