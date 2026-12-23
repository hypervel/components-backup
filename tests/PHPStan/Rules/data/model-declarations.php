<?php

declare(strict_types=1);

namespace ModelColumns;

use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Model;

class TicketColumns extends Columns
{
    public int $id;

    public string $subject;
}

#[UseColumns(TicketColumns::class)]
class Ticket extends Model
{
    public bool $timestamps = false;
}

class HiddenColumns extends Columns
{
    public int $id;

    protected string $subject;
}

#[UseColumns(TicketColumns::class)]
class CastingTicket extends Model
{
    public bool $timestamps = false;

    protected array $casts = ['subject' => 'string'];
}

#[UseColumns(TicketColumns::class)]
class CodedTicket extends Model
{
    protected ?string $primaryKey = 'code';

    public bool $timestamps = false;
}

class PlainModel extends Model
{
}

class ListedTicket extends Model
{
    protected array $visible = ['subject'];
}
