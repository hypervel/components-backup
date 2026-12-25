<?php

declare(strict_types=1);

namespace ModelColumns;

use Hypervel\Database\Eloquent\Attributes\Appended;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Casts\Attribute;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\Fillable;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Tests\PHPStan\Fixtures\Rules\SummarizesTickets;

class TicketColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    #[Fillable]
    public string $subject;
}

#[UseColumns(TicketColumns::class)]
class Ticket extends Model
{
    /**
     * @return Attribute<never, string>
     */
    #[Fillable]
    protected function headline(): Attribute
    {
        return Attribute::make(set: fn (string $value): array => ['subject' => $value]);
    }
}

class ProtectedColumns extends Columns
{
    protected string $subject;
}

class ReadonlyColumns extends Columns
{
    public readonly string $subject;
}

#[UseColumns(TicketColumns::class)]
class CastingTicket extends Model
{
    protected array $casts = ['subject' => 'string'];
}

#[UseColumns(TicketColumns::class)]
class CodedTicket extends Model
{
    protected ?string $primaryKey = 'code';
}

#[UseColumns(TicketColumns::class)]
class SummarizedTicket extends Model
{
    /**
     * @return Attribute<string, never>
     */
    #[Fillable]
    protected function summary(): Attribute
    {
        return Attribute::make(get: fn (): string => 'summary');
    }
}

class PlainModel extends Model
{
}

class ListedTicket extends Model
{
    protected array $visible = ['subject'];
}

// The accessor is declared in another file, so it is reported on the class.
#[UseColumns(TicketColumns::class)]
class TraitSummarizedTicket extends Model
{
    use SummarizesTickets;
}

#[UseColumns(TicketColumns::class)]
class LabeledTicket extends Model
{
    /**
     * @return Attribute<never, string>
     */
    #[Appended]
    protected function label(): Attribute
    {
        return Attribute::make(set: fn (string $value): array => ['subject' => $value]);
    }
}

// A marker on a method is only read on a model that declares its columns.
class UndeclaredLabeledTicket extends Model
{
    /**
     * @return Attribute<string, never>
     */
    #[Appended]
    protected function label(): Attribute
    {
        return Attribute::make(get: fn (): string => 'label');
    }
}
