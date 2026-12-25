<?php

declare(strict_types=1);

namespace DeclaredColumns;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\DateOnly;
use Hypervel\Database\Eloquent\Columns\Decimal;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Support\Collection;

use function PHPStan\Testing\assertType;

enum Status: string
{
    case Open = 'open';
}

// Columns two classes share are declared in a trait, which the analyzer reads like the class's own.
trait StampedColumns
{
    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}

class TicketColumns extends Columns
{
    use StampedColumns;

    #[PrimaryKey]
    public int $id;

    public string $subject;

    public ?int $priority;

    public float $score;

    public bool $is_open;

    #[Decimal(2)]
    public string $cost;

    public ?Status $status;

    /** @var list<string> */
    public array $labels;

    /** @var Collection<int, string> */
    public Collection $watchers;

    public int|string $owner_id;

    public ?CarbonImmutable $closed_at;

    #[DateOnly]
    public CarbonImmutable $due_on;
}

class UrgentTicketColumns extends TicketColumns
{
    public string $escalated_to;
}

#[UseColumns(TicketColumns::class)]
class Ticket extends Model
{
}

class InheritingTicket extends Ticket
{
}

#[UseColumns(UrgentTicketColumns::class)]
class UrgentTicket extends Ticket
{
}

function test(Ticket $ticket, InheritingTicket $inheriting, UrgentTicket $urgent): void
{
    assertType('int', $ticket->id);
    assertType('string', $ticket->subject);
    assertType('int|null', $ticket->priority);
    assertType('float', $ticket->score);
    assertType('bool', $ticket->is_open);
    assertType('string', $ticket->cost);
    assertType('DeclaredColumns\Status|null', $ticket->status);
    assertType('list<string>', $ticket->labels);
    assertType('Hypervel\Support\Collection<int, string>', $ticket->watchers);
    assertType('int|string', $ticket->owner_id);
    assertType('Carbon\CarbonImmutable|null', $ticket->closed_at);
    assertType('Carbon\CarbonImmutable', $ticket->due_on);
    assertType('Carbon\CarbonImmutable|null', $ticket->created_at);

    assertType('int|null', $inheriting->priority);
    assertType('string', $urgent->escalated_to);
    assertType('string', $urgent->subject);

    assertType('*ERROR*', $ticket->subjct);
    assertType('*ERROR*', $ticket->escalated_to);
}
