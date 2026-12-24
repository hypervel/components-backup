<?php

declare(strict_types=1);

namespace DeclaredColumnsWrites;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Casts\AsCollection;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\Cast;
use Hypervel\Database\Eloquent\Columns\DatabaseGenerated;
use Hypervel\Database\Eloquent\Columns\Decimal;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Support\Collection;

enum Status: string
{
    case Open = 'open';
}

class TicketColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    public ?int $priority;

    public float $score;

    #[Decimal(2)]
    public string $cost;

    public Status $status;

    /** @var list<string> */
    public array $labels;

    /** @var Collection<int, string> */
    #[Cast(AsCollection::class)]
    public Collection $watchers;

    public int|string $owner_id;

    public ?CarbonImmutable $closed_at;
}

#[UseColumns(TicketColumns::class)]
class Ticket extends Model
{
}

function accepted(Ticket $ticket): void
{
    $ticket->priority = 5;
    $ticket->priority = null;
    $ticket->score = 5;
    $ticket->score = 4.5;
    $ticket->cost = '19.90';
    $ticket->status = Status::Open;
    $ticket->labels = ['urgent'];
    $ticket->watchers = new Collection(['Taylor']);
    $ticket->watchers = ['Taylor'];
    $ticket->owner_id = 5;
    $ticket->owner_id = 'a-uuid';
    $ticket->closed_at = new DateTimeImmutable;
    $ticket->closed_at = null;
}

function rejected(Ticket $ticket): void
{
    $ticket->priority = '5';
    $ticket->score = '4.5';
    $ticket->cost = 19.9;
    $ticket->status = 'open';
    $ticket->status = null;
    $ticket->labels = 'urgent';
    $ticket->owner_id = 1.5;
    $ticket->closed_at = '2026-01-01 00:00:00';
}

class InvoiceColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    #[DatabaseGenerated]
    public int $total;
}

#[UseColumns(InvoiceColumns::class)]
class Invoice extends Model
{
}

function neverWritable(Invoice $invoice, Ticket $ticket): void
{
    $invoice->total = 5;
    $ticket->watchers = null;
}
