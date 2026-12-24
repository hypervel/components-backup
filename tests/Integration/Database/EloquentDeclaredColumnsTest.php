<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Database\EloquentDeclaredColumnsTest;

use Carbon\CarbonImmutable;
use DateTime;
use DateTimeZone;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Casts\AsCollection;
use Hypervel\Database\Eloquent\Casts\Attribute;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\Cast;
use Hypervel\Database\Eloquent\Columns\Concerns\SoftDeleteColumns;
use Hypervel\Database\Eloquent\Columns\Concerns\TimestampColumns;
use Hypervel\Database\Eloquent\Columns\DatabaseDefault;
use Hypervel\Database\Eloquent\Columns\DatabaseGenerated;
use Hypervel\Database\Eloquent\Columns\DateOnly;
use Hypervel\Database\Eloquent\Columns\Decimal;
use Hypervel\Database\Eloquent\Concerns\HasUuids;
use Hypervel\Database\Eloquent\MissingAttributeException;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Database\Eloquent\Relations\BelongsToMany;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Database\Eloquent\Relations\HasManyThrough;
use Hypervel\Database\Eloquent\Relations\MorphMany;
use Hypervel\Database\Eloquent\Relations\MorphTo;
use Hypervel\Database\Eloquent\Relations\Pivot;
use Hypervel\Database\Eloquent\SoftDeletes;
use Hypervel\Database\Events\QueryExecuted;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Support\Carbon;
use Hypervel\Support\Collection;
use Hypervel\Support\Exceptions\MathException;
use Hypervel\Support\Facades\DB;
use Hypervel\Support\Facades\Schema;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

use function array_keys;
use function array_map;
use function date_default_timezone_get;
use function explode;
use function implode;
use function serialize;
use function sprintf;
use function strlen;
use function strtoupper;
use function ucwords;
use function unserialize;

class EloquentDeclaredColumnsTest extends DatabaseTestCase
{
    protected function afterRefreshingDatabase(): void
    {
        Schema::create('airlines', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('flights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('airline_id');
            $table->string('number');
            $table->integer('capacity')->nullable();
            $table->decimal('price', 10, 2);
            $table->string('status');
            $table->json('tags')->nullable();
            $table->json('crew')->nullable();
            $table->float('rating')->nullable();
            $table->boolean('is_charter')->default(false);
            $table->integer('votes')->default(7);
            $table->integer('doubled_votes')->storedAs('votes * 2');
            $table->dateTime('departed_at')->nullable();
            $table->date('inspected_on')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('passengers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('miles')->default(0);
            $table->timestamps();
        });

        Schema::create('flight_passenger', function (Blueprint $table) {
            $table->foreignId('flight_id');
            $table->foreignId('passenger_id');
            $table->string('seat')->nullable();
            $table->timestamps();
        });

        Schema::create('airline_passenger', function (Blueprint $table) {
            $table->foreignId('airline_id');
            $table->foreignId('passenger_id');
        });

        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->morphs('notable');
            $table->string('body');
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('subject');
            $table->string('status')->default('open');
        });
    }

    private function flight(array $attributes = []): Flight
    {
        $airline = Airline::query()->create(['name' => 'Hypervel Air']);

        return Flight::query()->create($attributes + [
            'airline_id' => $airline->id,
            'number' => 'HV100',
            'price' => '199.5',
            'status' => FlightStatus::Scheduled,
        ]);
    }

    public function testReadsUseTheDeclaredTypes(): void
    {
        $created = $this->flight([
            'capacity' => 180,
            'tags' => ['direct'],
            'crew' => new Collection(['Ada', 'Grace']),
            'rating' => 4,
            'departed_at' => CarbonImmutable::parse('2026-01-05 09:00:00'),
            'inspected_on' => CarbonImmutable::parse('2026-01-04 16:30:00'),
        ]);

        $flight = Flight::query()->find($created->id);

        $this->assertSame(1, $flight->id);
        $this->assertSame(180, $flight->capacity);
        $this->assertSame('199.50', $flight->price);
        $this->assertSame(FlightStatus::Scheduled, $flight->status);
        $this->assertSame(['direct'], $flight->tags);
        $this->assertSame(['Ada', 'Grace'], $flight->crew->all());
        $this->assertSame(4.0, $flight->rating);
        $this->assertFalse($flight->is_charter);
        $this->assertSame('2026-01-05 09:00:00', $flight->departed_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-01-04 00:00:00', $flight->inspected_on->format('Y-m-d H:i:s'));
        $this->assertInstanceOf(CarbonImmutable::class, $flight->created_at);
    }

    public function testNullableColumnsReadNull(): void
    {
        $flight = Flight::query()->find($this->flight()->id);

        $this->assertNull($flight->capacity);
        $this->assertNull($flight->tags);
        $this->assertNull($flight->crew);
        $this->assertNull($flight->rating);
        $this->assertNull($flight->departed_at);
        $this->assertNull($flight->inspected_on);
    }

    public function testTimestampColumnsAreDatesWhileTimestampsAreOff(): void
    {
        $flight = Flight::query()->find($this->flight()->id);

        Flight::withoutTimestamps(function () use ($flight) {
            $this->assertInstanceOf(CarbonImmutable::class, $flight->created_at);
        });
    }

    public function testWritesStoreTheFormTheTypeNames(): void
    {
        $flight = new Flight;

        $flight->capacity = 180;
        $flight->number = 'HV100';
        $flight->is_charter = true;
        $flight->rating = 4;
        $flight->price = '199.5';
        $flight->status = FlightStatus::Boarding;
        $flight->tags = ['direct' => true];
        $flight->capacity = null;

        $this->assertSame([
            'capacity' => null,
            'number' => 'HV100',
            'is_charter' => true,
            'rating' => 4.0,
            'price' => '199.50',
            'status' => 'boarding',
            'tags' => '{"direct":true}',
        ], $flight->getAttributes());

        $this->assertSame(FlightStatus::Boarding, $flight->status);
        $this->assertSame(['direct' => true], $flight->tags);
    }

    #[DataProvider('rejectedWrites')]
    public function testWritesOfAnotherTypeAreRejected(string $column, mixed $value, string $accepts, string $given): void
    {
        $flight = new Flight;

        try {
            $flight->{$column} = $value;
            $this->fail("Writing [{$column}] should have been rejected.");
        } catch (InvalidArgumentException $exception) {
            $this->assertSame(
                sprintf('The column [%s] on [%s] accepts [%s], but [%s] was given.', $column, Flight::class, $accepts, $given),
                $exception->getMessage(),
            );
        }

        $this->assertArrayNotHasKey($column, $flight->getAttributes());
    }

    /**
     * @return array<string, array{string, mixed, string, string}>
     */
    public static function rejectedWrites(): array
    {
        return [
            'numeric string to int' => ['capacity', '180', 'int', 'string'],
            'bool to int' => ['capacity', true, 'int', 'bool'],
            'float to int' => ['capacity', 1.5, 'int', 'float'],
            'int to string' => ['number', 100, 'string', 'int'],
            'int to bool' => ['is_charter', 1, 'bool', 'int'],
            'numeric string to float' => ['rating', '4.5', 'float', 'string'],
            'JSON text to array' => ['tags', '["direct"]', 'array', 'string'],
            'object to array' => ['tags', new stdClass, 'array', 'stdClass'],
            'text to date' => ['departed_at', '2026-01-05 09:00:00', 'DateTimeInterface', 'string'],
            'empty text to date' => ['departed_at', '', 'DateTimeInterface', 'string'],
            'text to day' => ['inspected_on', '2026-01-05', 'DateTimeInterface', 'string'],
            'float to decimal' => ['price', 199.5, 'string', 'float'],
            'int to decimal' => ['price', 199, 'string', 'int'],
            'backing value to enum' => ['status', 'boarding', FlightStatus::class, 'string'],
            'another enum to enum' => ['status', OtherStatus::Boarding, FlightStatus::class, OtherStatus::class],
            'numeric string to foreign key' => ['airline_id', '1', 'int', 'string'],
        ];
    }

    public function testNullIsRejectedForColumnsThatAreNotNullable(): void
    {
        $flight = new Flight;

        foreach (['number', 'status', 'price'] as $column) {
            try {
                $flight->{$column} = null;
                $this->fail("Writing null to [{$column}] should have been rejected.");
            } catch (InvalidArgumentException $exception) {
                $this->assertSame("The column [{$column}] on [" . Flight::class . '] is not nullable.', $exception->getMessage());
            }
        }
    }

    public function testDecimalsThatAreNotNumbersAreRejected(): void
    {
        $flight = new Flight;

        $this->expectException(MathException::class);

        $flight->price = 'free';
    }

    public function testDatesAreStoredInTheDefaultTimezone(): void
    {
        $flight = new Flight;
        $departure = new Carbon('2026-01-05 09:00:00', 'America/New_York');
        $expected = CarbonImmutable::instance($departure)->setTimezone(date_default_timezone_get());

        $flight->departed_at = $departure;

        $this->assertSame($expected->format('Y-m-d H:i:s'), $flight->getAttributes()['departed_at']);
        $this->assertTrue($flight->departed_at->equalTo($departure));
        $this->assertSame('America/New_York', $departure->getTimezone()->getName());

        $flight->departed_at = new DateTime('2026-01-05T09:00:00+09:00');

        $this->assertSame(
            (new DateTime('2026-01-05T09:00:00+09:00'))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s'),
            $flight->getAttributes()['departed_at'],
        );
    }

    public function testDateOnlyColumnsKeepTheCallersDay(): void
    {
        $flight = new Flight;

        $flight->inspected_on = CarbonImmutable::parse('2026-01-05 00:30:00', 'Asia/Tokyo');

        $this->assertSame('2026-01-05', $flight->getAttributes()['inspected_on']);
        $this->assertSame('2026-01-05 00:00:00', $flight->inspected_on->format('Y-m-d H:i:s'));
    }

    public function testNamesThatAreNotColumnsCannotBeWritten(): void
    {
        $flight = new Flight;

        try {
            $flight->capcity = 180;
            $this->fail('An undeclared name was written.');
        } catch (LogicException $exception) {
            $this->assertSame('The attribute [capcity] is not a column of [' . Flight::class . '].', $exception->getMessage());
        }

        try {
            $flight->forceFill(['tags->code' => 'HV']);
            $this->fail('A JSON path was written on a model.');
        } catch (LogicException $exception) {
            $this->assertSame('The JSON path [tags->code] cannot be written on [' . Flight::class . ']. Assign the whole value of [tags], or update the path with a query.', $exception->getMessage());
        }

        $this->expectException(LogicException::class);

        (new Flight)->forceFill(['capcity' => 180]);
    }

    public function testUnsetColumnsThatAreNotNullableCannotBeRead(): void
    {
        $flight = new Flight;

        $this->assertNull($flight->capacity);
        $this->assertFalse(isset($flight->number));
        $this->assertNull($flight->number ?? null);

        $this->expectException(MissingAttributeException::class);

        $flight->number;
    }

    public function testAccessorsAndMutatorsDecideTheirOwnValues(): void
    {
        $passenger = new Passenger;

        $passenger->full_name = 'taylor otwell';

        $this->assertSame('taylor otwell', $passenger->getAttributes()['name']);
        $this->assertSame('Taylor Otwell', $passenger->name);
        $this->assertSame('TO', $passenger->initials);
    }

    public function testDatabaseDefaultsAreReadBackAfterAnInsertThatLeftThemOut(): void
    {
        $flight = $this->flight();

        $this->assertSame(7, $flight->votes);
        $this->assertFalse($flight->is_charter);
        $this->assertSame(14, $flight->doubled_votes);
        $this->assertFalse($flight->isDirty());

        $supplied = $this->flight(['votes' => 3, 'is_charter' => true]);

        $this->assertSame(3, $supplied->votes);
        $this->assertTrue($supplied->is_charter);
        $this->assertSame(6, $supplied->doubled_votes);
    }

    public function testDatabaseDefaultsAreNotReadBackAfterAnUpdate(): void
    {
        $passenger = Passenger::query()->create(['name' => 'Taylor']);

        $this->assertSame(0, $passenger->miles);

        $queries = [];
        DB::listen(function (QueryExecuted $event) use (&$queries) {
            $queries[] = $event->sql;
        });

        $passenger->update(['name' => 'Abigail']);

        $this->assertCount(1, $queries);
    }

    public function testAModelThatDoesNotIncrementReadsDatabaseDefaultsFromTheInsertItself(): void
    {
        $queries = [];
        DB::listen(function (QueryExecuted $event) use (&$queries) {
            $queries[] = $event->sql;
        });

        $ticket = Ticket::query()->create(['subject' => 'Lost luggage']);

        $this->assertCount(1, $queries);
        $this->assertSame('open', $ticket->status);
        $this->assertFalse($ticket->isDirty());
    }

    public function testSaveOrIgnoreReadsDatabaseDefaultsFromTheInsertItself(): void
    {
        $queries = [];
        DB::listen(function (QueryExecuted $event) use (&$queries) {
            $queries[] = $event->sql;
        });

        $passenger = new Passenger(['name' => 'Taylor']);

        $this->assertTrue($passenger->saveOrIgnore());
        $this->assertCount(1, $queries);
        $this->assertSame(1, $passenger->id);
        $this->assertSame(0, $passenger->miles);
        $this->assertFalse($passenger->isDirty());
    }

    public function testGeneratedColumnsAreReadBackAfterEveryWrite(): void
    {
        $flight = $this->flight();

        $flight->update(['votes' => 10]);
        $this->assertSame(20, $flight->doubled_votes);

        $flight->increment('votes', 2);
        $this->assertSame(12, $flight->votes);
        $this->assertSame(24, $flight->doubled_votes);
    }

    public function testGeneratedColumnsCannotBeWritten(): void
    {
        $flight = $this->flight();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The column [doubled_votes] on [' . Flight::class . '] is generated by the database and cannot be written.');

        $flight->doubled_votes = 5;
    }

    public function testAnAccessorDecidesWhetherAnUnsetColumnIsSet(): void
    {
        $report = new Report;

        $this->assertSame('Untitled', $report->title);
        $this->assertTrue(isset($report->title));
        $this->assertFalse(isset($report->summary));
    }

    public function testSavingAndDirtyChecks(): void
    {
        $flight = Flight::query()->find($this->flight(['capacity' => 180, 'tags' => ['a' => 1], 'rating' => 4.5])->id);

        $flight->capacity = 180;
        $flight->price = '199.50';
        $flight->is_charter = false;
        $flight->rating = 4.5;
        $flight->tags = ['a' => 1];
        $flight->status = FlightStatus::Scheduled;
        $this->assertFalse($flight->isDirty());

        $flight->capacity = 200;
        $flight->tags = ['a' => 1, 'b' => 2];
        $this->assertSame(['capacity', 'tags'], array_keys($flight->getDirty()));
        $flight->save();

        $fresh = $flight->fresh();
        $this->assertSame(200, $fresh->capacity);
        $this->assertSame(['a' => 1, 'b' => 2], $fresh->tags);
    }

    public function testHydratingAndSerializingManyModels(): void
    {
        $this->flight(['capacity' => 180, 'crew' => new Collection(['Ada'])]);
        $this->flight(['number' => 'HV200']);

        $flights = Flight::query()->orderBy('id')->get();

        $this->assertSame([180, null], $flights->pluck('capacity')->all());

        $array = $flights->toArray();
        $this->assertSame('scheduled', $array[0]['status']);
        $this->assertSame('199.50', $array[0]['price']);
        $this->assertSame(['Ada'], $array[0]['crew']);
        $this->assertFalse($array[0]['is_charter']);
        $this->assertSame(7, $array[0]['votes']);
        $this->assertIsString($array[0]['created_at']);
        $this->assertNull($array[1]['capacity']);

        $restored = unserialize(serialize($flights->first()));
        $this->assertSame(180, $restored->capacity);
        $this->assertInstanceOf(CarbonImmutable::class, $restored->created_at);
    }

    public function testRelationsAndAggregates(): void
    {
        $flight = $this->flight();
        $airline = Airline::query()->withCount('flights')->with('flights')->first();

        $this->assertSame(1, $airline->flights_count);
        $this->assertSame($flight->id, $airline->flights->first()->id);
        $this->assertSame('Hypervel Air', $flight->airline()->getResults()->name);

        $created = $airline->flights()->create(['number' => 'HV300', 'price' => '10', 'status' => FlightStatus::Scheduled]);
        $this->assertSame($airline->id, $created->airline_id);

        $made = $airline->flights()->make(['number' => 'HV400']);
        $this->assertSame($airline->id, $made->airline_id);

        $max = Flight::query()->selectRaw('max(price) as top_price')->withCasts(['top_price' => 'decimal:2'])->first();
        $this->assertSame('199.50', $max->top_price);
    }

    public function testQueryCastsCannotNameADeclaredColumn(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The column [price] on [' . Flight::class . '] takes its type from the columns class, so withCasts() cannot cast it.');

        Flight::query()->withCasts(['price' => 'float']);
    }

    public function testPolymorphicIdsHoldIntegersOrStrings(): void
    {
        $airline = Airline::query()->create(['name' => 'Hypervel Air']);

        $note = $airline->notes()->create(['body' => 'On time']);

        $this->assertSame($airline->id, $note->notable_id);
        $this->assertTrue($note->notable()->getResults()->is($airline));
        $this->assertSame('On time', Airline::query()->with('notes')->first()->notes->first()->body);

        $note->notable_id = 'a-string-id';
        $this->assertSame('a-string-id', $note->notable_id);

        $this->expectException(InvalidArgumentException::class);

        $note->notable_id = 1.5;
    }

    public function testDeclaredPivotClasses(): void
    {
        $flight = $this->flight();
        $passenger = Passenger::query()->create(['name' => 'Taylor']);

        $passenger->flights()->attach($flight->id, ['seat' => '12A']);

        $pivot = Passenger::query()->with('flights')->first()->flights->first()->pivot;

        $this->assertInstanceOf(Seat::class, $pivot);
        $this->assertSame('12A', $pivot->seat);
        $this->assertSame($flight->id, $pivot->flight_id);
        $this->assertInstanceOf(CarbonImmutable::class, $pivot->created_at);

        $passenger->flights()->updateExistingPivot($flight->id, ['seat' => '14C']);
        $this->assertSame('14C', $flight->passengers()->first()->pivot->seat);

        try {
            $passenger->flights()->updateExistingPivot($flight->id, ['seat' => 14]);
            $this->fail('A pivot column took a value of another type.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('The column [seat] on [' . Seat::class . '] accepts [string], but [int] was given.', $exception->getMessage());
        }

        $passenger->flights()->sync([]);
        $this->assertSame(0, $flight->passengers()->count());
    }

    public function testPivotsWithoutAClassOfTheirOwn(): void
    {
        $airline = Airline::query()->create(['name' => 'Hypervel Air']);
        $passenger = Passenger::query()->create(['name' => 'Taylor']);

        $passenger->airlines()->attach($airline);

        $loaded = Passenger::query()->with('airlines')->first()->airlines->first();

        $this->assertSame('Hypervel Air', $loaded->name);
        $this->assertSame($passenger->id, $loaded->pivot->passenger_id);
    }

    public function testNewModelsWorkWithKeysAndQueries(): void
    {
        $airline = new Airline(['name' => 'Unsaved']);

        $this->assertNull($airline->getKey());
        $this->assertFalse($airline->is(new Airline));
        $this->assertSame(0, $airline->flights()->count());
        $this->assertCount(0, $airline->flights()->getResults());
        $this->assertCount(0, $airline->passengersByFlight()->getResults());

        // Relations of a model without keys find nothing, as they do for a model that declares no columns.
        $this->assertNull((new Flight)->airline()->getResults());
        $this->assertFalse((new Flight)->airline()->is($airline));
        $this->assertSame(0, (new Passenger)->flights()->count());
        $this->assertCount(0, (new Passenger)->flights()->getResults());

        $first = Airline::query()->firstOrNew(['name' => 'Unsaved']);
        $this->assertFalse($first->exists);

        $first->save();
        $this->assertSame(1, $first->id);

        $updated = Airline::query()->updateOrCreate(['name' => 'Unsaved'], ['name' => 'Saved']);
        $this->assertSame('Saved', $updated->name);

        $copy = $updated->replicate();
        $copy->save();
        $this->assertSame(2, $copy->id);
    }

    public function testRetrievedModelsThatDidNotSelectAKeyDoNotReadItAsNull(): void
    {
        $this->flight();

        $withoutForeignKey = Flight::query()->select('id')->first();

        try {
            $withoutForeignKey->airline()->getResults();
            $this->fail('A relation read a foreign key that was not selected as null.');
        } catch (MissingAttributeException $exception) {
            $this->assertTrue($exception->isFor($withoutForeignKey, 'airline_id'));
        }

        $this->expectException(MissingAttributeException::class);

        Flight::query()->select('number')->first()->getKey();
    }

    public function testIssetIsFalseForAColumnARetrievedModelDidNotSelect(): void
    {
        $id = $this->flight()->id;

        $flight = Flight::query()->select('number')->first();

        $this->assertFalse(isset($flight->id));
        $this->assertFalse(isset($flight->capacity));
        $this->assertTrue(isset($flight->number));

        // Without the key to compare, the rows are counted.
        $this->assertCount(1, Flight::query()->select('number')->findManyOrFail([$id]));
    }

    public function testRelationsOnNamesThatAreNotColumnsAreRejected(): void
    {
        $flight = new Flight;

        try {
            $flight->carrier()->getResults();
            $this->fail('A relation read a foreign key that is not a column.');
        } catch (LogicException $exception) {
            $this->assertSame('The key [carrier_id] is not a column of [' . Flight::class . '].', $exception->getMessage());
        }

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The key [airline_uuid] is not a column of [' . Airline::class . '].');

        (new Airline)->flightsByUuid()->count();
    }

    public function testTheKeyTypeFollowsTheKeyColumn(): void
    {
        $this->assertSame('int', (new Airline)->getKeyType());
        $this->assertTrue((new Airline)->getIncrementing());

        $ticket = Ticket::query()->create(['subject' => 'Lost luggage']);

        $this->assertSame('string', $ticket->getKeyType());
        $this->assertFalse($ticket->getIncrementing());
        $this->assertSame(36, strlen($ticket->id));
        $this->assertSame('Lost luggage', Ticket::query()->find($ticket->id)->subject);
    }

    public function testSoftDeletes(): void
    {
        $flight = $this->flight();

        $flight->delete();

        $this->assertInstanceOf(CarbonImmutable::class, $flight->deleted_at);
        $this->assertNull(Flight::query()->find($flight->id));
        $this->assertTrue(Flight::withTrashed()->find($flight->id)->trashed());

        $flight->restore();
        $this->assertNull($flight->deleted_at);
    }
}

enum FlightStatus: string
{
    case Scheduled = 'scheduled';
    case Boarding = 'boarding';
}

enum OtherStatus: string
{
    case Boarding = 'boarding';
}

class AirlineColumns extends Columns
{
    use TimestampColumns;

    public int $id;

    public string $name;
}

class FlightColumns extends Columns
{
    use SoftDeleteColumns;
    use TimestampColumns;

    public int $id;

    public int $airline_id;

    public string $number;

    public ?int $capacity;

    #[Decimal(2)]
    public string $price;

    public FlightStatus $status;

    /** @var null|array<array-key, mixed> */
    public ?array $tags;

    /** @var null|Collection<int, string> */
    #[Cast(AsCollection::class)]
    public ?Collection $crew;

    public ?float $rating;

    #[DatabaseDefault]
    public bool $is_charter;

    #[DatabaseDefault]
    public int $votes;

    #[DatabaseGenerated]
    public int $doubled_votes;

    public ?CarbonImmutable $departed_at;

    #[DateOnly]
    public ?CarbonImmutable $inspected_on;
}

class PassengerColumns extends Columns
{
    use TimestampColumns;

    public int $id;

    public string $name;

    #[DatabaseDefault]
    public int $miles;
}

class SeatColumns extends Columns
{
    use TimestampColumns;

    public int $flight_id;

    public int $passenger_id;

    public ?string $seat;
}

class NoteColumns extends Columns
{
    public int $id;

    public string $notable_type;

    public int|string $notable_id;

    public string $body;
}

class TicketColumns extends Columns
{
    public string $id;

    public string $subject;

    #[DatabaseDefault]
    public string $status;
}

#[UseColumns(AirlineColumns::class)]
class Airline extends Model
{
    protected array $fillable = ['name'];

    /** @return HasMany<Flight, $this> */
    public function flights(): HasMany
    {
        return $this->hasMany(Flight::class);
    }

    /** @return HasMany<Flight, $this> */
    public function flightsByUuid(): HasMany
    {
        return $this->hasMany(Flight::class, 'airline_id', 'airline_uuid');
    }

    /** @return MorphMany<Note, $this> */
    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable');
    }

    /** @return HasManyThrough<Passenger, Flight, $this> */
    public function passengersByFlight(): HasManyThrough
    {
        return $this->hasManyThrough(Passenger::class, Flight::class, 'airline_id', 'id', 'id', 'id');
    }
}

#[UseColumns(FlightColumns::class)]
class Flight extends Model
{
    use SoftDeletes;

    protected array $fillable = [
        'airline_id', 'number', 'capacity', 'price', 'status', 'tags', 'crew', 'rating', 'is_charter', 'votes', 'departed_at', 'inspected_on',
    ];

    /** @return BelongsTo<Airline, $this> */
    public function airline(): BelongsTo
    {
        return $this->belongsTo(Airline::class);
    }

    /** @return BelongsTo<Airline, $this> */
    public function carrier(): BelongsTo
    {
        return $this->belongsTo(Airline::class);
    }

    /** @return BelongsToMany<Passenger, $this, Seat> */
    public function passengers(): BelongsToMany
    {
        return $this->belongsToMany(Passenger::class)->using(Seat::class)->withPivot('seat')->withTimestamps();
    }
}

#[UseColumns(PassengerColumns::class)]
class Passenger extends Model
{
    protected array $fillable = ['name'];

    /** @return BelongsToMany<Flight, $this, Seat> */
    public function flights(): BelongsToMany
    {
        return $this->belongsToMany(Flight::class)->using(Seat::class)->withPivot('seat')->withTimestamps();
    }

    /** @return BelongsToMany<Airline, $this> */
    public function airlines(): BelongsToMany
    {
        return $this->belongsToMany(Airline::class);
    }

    /** @return Attribute<string, never> */
    protected function name(): Attribute
    {
        return Attribute::make(get: fn (string $value): string => ucwords($value));
    }

    /** @return Attribute<never, string> */
    protected function fullName(): Attribute
    {
        return Attribute::make(set: fn (string $value): array => ['name' => $value]);
    }

    /** @return Attribute<string, never> */
    protected function initials(): Attribute
    {
        return Attribute::make(get: fn (): string => implode('', array_map(
            static fn (string $word): string => strtoupper($word[0]),
            explode(' ', $this->attributes['name']),
        )));
    }
}

#[UseColumns(SeatColumns::class)]
class Seat extends Pivot
{
}

class ReportColumns extends Columns
{
    public int $id;

    public ?string $title;

    #[DatabaseGenerated]
    public ?array $summary;
}

#[UseColumns(ReportColumns::class)]
class Report extends Model
{
    public bool $timestamps = false;

    /** @return Attribute<string, never> */
    protected function title(): Attribute
    {
        return Attribute::make(get: fn (?string $value): string => $value ?? 'Untitled');
    }
}

#[UseColumns(NoteColumns::class)]
class Note extends Model
{
    public bool $timestamps = false;

    protected array $fillable = ['body'];

    /** @return MorphTo<Model, $this> */
    public function notable(): MorphTo
    {
        return $this->morphTo();
    }
}

#[UseColumns(TicketColumns::class)]
class Ticket extends Model
{
    use HasUuids;

    public bool $timestamps = false;

    protected array $fillable = ['subject'];
}
