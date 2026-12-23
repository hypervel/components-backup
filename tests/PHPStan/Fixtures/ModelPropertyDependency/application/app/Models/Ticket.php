<?php

declare(strict_types=1);

namespace ModelPropertyDependency\Models;

use Hypervel\Database\Eloquent\Attributes\UseColumns;

#[UseColumns(TicketColumns::class)]
class Ticket extends BaseModel
{
    public bool $timestamps = false;
}
