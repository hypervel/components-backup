<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Database\EloquentDeclaredColumnsTest;

use Carbon\CarbonImmutable;
use DateTime;
use DateTimeZone;
use Hypervel\Database\Eloquent\Attributes\Touches;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\DatabaseDefault;
use Hypervel\Database\Eloquent\Columns\DatabaseGenerated;
use Hypervel\Database\Eloquent\Columns\DateOnly;
use Hypervel\Database\Eloquent\Columns\Decimal;
use Hypervel\Database\Eloquent\Columns\DeletedAt;
use Hypervel\Database\Eloquent\Columns\Fillable;
use Hypervel\Database\Eloquent\Columns\Hashed;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Columns\Uuid;
use Hypervel\Database\Eloquent\MissingAttributeException;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Database\Eloquent\Relations\BelongsToMany;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Database\Eloquent\Relations\HasManyThrough;
use Hypervel\Database\Eloquent\Relations\HasOne;
use Hypervel\Database\Eloquent\Relations\MorphMany;
use Hypervel\Database\Eloquent\Relations\MorphTo;
use Hypervel\Database\Eloquent\Relations\Pivot;
use Hypervel\Database\Eloquent\SoftDeletes;
use Hypervel\Database\Events\QueryExecuted;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Support\Carbon;
use Hypervel\Support\Collection;
use Hypervel\Support\Facades\DB;
use Hypervel\Support\Facades\Hash;
use Hypervel\Support\Facades\Schema;
use Hypervel\Support\Str;
use Hypervel\Testbench\Attributes\RequiresDatabase;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;

use function array_keys;
use function date_default_timezone_get;
use function serialize;
use function strlen;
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

        // MySQL has no RETURNING, so it reads the defaults back with a second query.
        $this->assertCount($this->driver === 'mysql' ? 2 : 1, $queries);
        $this->assertSame('open', $ticket->status);
        $this->assertFalse($ticket->isDirty());
        $this->assertSame(36, strlen($ticket->id));
        $this->assertSame('Lost luggage', Ticket::query()->find($ticket->id)->subject);
    }

    #[RequiresDatabase(['mariadb', 'pgsql', 'sqlite'])]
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

        // A soft delete leaves the votes alone, so they are changed behind the model to show the read.
        Flight::query()->toBase()->where('id', $flight->id)->update(['votes' => 20]);
        $flight->delete();
        $this->assertSame(40, $flight->doubled_votes);
        $this->assertFalse($flight->isDirty());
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

    public function testAMarkedPivotRelationIsTouchedAndFoundFromItsOtherSide(): void
    {
        CarbonImmutable::setTestNow('2017-10-10 08:10:10');

        $carrier = Carrier::query()->create(['name' => 'Hypervel Air']);
        $traveler = Traveler::query()->create(['name' => 'Taylor']);

        CarbonImmutable::setTestNow('2017-10-10 09:10:10');

        // The carrier touches its frequent flyers, so attaching one from the traveler's side touches the traveler.
        $traveler->carriers()->attach($carrier->id);

        $this->assertSame('2017-10-10 09:10:10', $traveler->fresh()->updated_at->toDateTimeString());

        CarbonImmutable::setTestNow('2017-10-10 10:10:10');

        $carrier->update(['name' => 'Hypervel Airways']);

        $this->assertSame('2017-10-10 10:10:10', $traveler->fresh()->updated_at->toDateTimeString());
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

        // The copy holds the columns, not the count its source was fetched with.
        $copy = Airline::query()->withCount('flights')->findOrFail($updated->id)->replicate();
        $copy->save();
        $this->assertSame(2, $copy->id);
        $this->assertArrayNotHasKey('flights_count', $copy->getAttributes());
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

    #[TestWith(['save'])]
    #[TestWith(['delete'])]
    #[TestWith(['refresh'])]
    #[TestWith(['fresh'])]
    public function testAModelFetchedWithoutItsKeyIsNotFoundByAKeyAssignedLater(string $method): void
    {
        $other = $this->flight(['number' => 'HV200']);
        $this->flight();

        $flight = Flight::query()->select('number')->where('number', 'HV100')->sole();
        $flight->id = $other->id;
        $flight->number = 'HV300';

        try {
            $flight->{$method}();
            $this->fail('A model fetched without its key reached the row of the key assigned to it.');
        } catch (MissingAttributeException $exception) {
            $this->assertTrue($exception->isFor($flight, 'id'));
        }

        $this->assertSame('HV200', $other->fresh()->number);
        $this->assertFalse($other->fresh()->trashed());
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

    #[TestWith(['latest'])]
    #[TestWith(['oldest'])]
    public function testOrderingByCreationTimeNeedsAMarkedColumn(string $method): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($method . '() needs a column to order by: [' . Note::class . '] marks no column with #[CreatedAt].');

        Note::query()->{$method}();
    }

    public function testAnInsertNamesTheRequiredColumnsItLeavesOut(): void
    {
        $message = 'Cannot insert a [' . Flight::class . '] model without [airline_id, price, status]: a column that is not nullable needs a value, a default or a marker that says where its value comes from.';

        try {
            (new Flight(['number' => 'HV100']))->save();
            $this->fail('An insert that left out required columns was sent to the database.');
        } catch (LogicException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);

        (new Flight(['number' => 'HV100']))->saveOrIgnore();
    }

    public function testAnInsertWithoutTimestampsNamesTheTimestampItLeavesOut(): void
    {
        $this->assertSame('opened_at', (new Logbook)->getCreatedAtColumn());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Cannot insert a [' . Logbook::class . '] model without [opened_at]');

        Model::withoutTimestamps(fn () => (new Logbook)->save());
    }

    public function testAQueryInsertFillsTheColumnsMarkedForAnId(): void
    {
        Ticket::query()->upsert([['subject' => 'Lost bag']], 'id');

        $this->assertTrue(Str::isUuid(Ticket::query()->sole()->id));
    }

    public function testOneOfManyNeedsAKeyOnTheRelatedModel(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ofMany() needs the key of [' . Sighting::class . '] to pick one row when several tie, and the model has none.');

        (new Airline)->latestSighting();
    }

    public function testAHashedColumnStoresAHashOfWhatIsWritten(): void
    {
        $account = new Account;
        $account->password = 'secret';

        $hash = $account->getAttributes()['password'];

        $this->assertTrue(Hash::check('secret', $hash));
        $this->assertSame($hash, $account->password);

        // A value that is already a hash is stored as it is, which is how a factory gives many models one hash.
        $account->password = $existing = Hash::make('other');

        $this->assertSame($existing, $account->getAttributes()['password']);
    }
}

enum FlightStatus: string
{
    case Scheduled = 'scheduled';
    case Boarding = 'boarding';
}

class AirlineColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    #[Fillable]
    public string $name;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}

class FlightColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    #[Fillable]
    public int $airline_id;

    #[Fillable]
    public string $number;

    #[Fillable]
    public ?int $capacity;

    #[Fillable]
    #[Decimal(2)]
    public string $price;

    #[Fillable]
    public FlightStatus $status;

    /** @var null|array<array-key, mixed> */
    #[Fillable]
    public ?array $tags;

    /** @var null|Collection<int, string> */
    #[Fillable]
    public ?Collection $crew;

    #[Fillable]
    public ?float $rating;

    #[Fillable]
    #[DatabaseDefault]
    public bool $is_charter;

    #[Fillable]
    #[DatabaseDefault]
    public int $votes;

    #[DatabaseGenerated]
    public int $doubled_votes;

    #[Fillable]
    public ?CarbonImmutable $departed_at;

    #[Fillable]
    #[DateOnly]
    public ?CarbonImmutable $inspected_on;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;

    #[DeletedAt]
    public ?CarbonImmutable $deleted_at;
}

class PassengerColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    #[Fillable]
    public string $name;

    #[DatabaseDefault]
    public int $miles;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}

class SeatColumns extends Columns
{
    public int $flight_id;

    public int $passenger_id;

    public ?string $seat;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}

class NoteColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    public string $notable_type;

    public int|string $notable_id;

    #[Fillable]
    public string $body;
}

class TicketColumns extends Columns
{
    #[PrimaryKey]
    #[Uuid]
    public string $id;

    #[Fillable]
    public string $subject;

    #[DatabaseDefault]
    public string $status;
}

class LogbookColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    #[CreatedAt]
    public CarbonImmutable $opened_at;
}

class SightingColumns extends Columns
{
    public int $airline_id;

    public CarbonImmutable $seen_at;
}

class AccountColumns extends Columns
{
    #[Hashed]
    public string $password;
}

#[UseColumns(AccountColumns::class)]
class Account extends Model
{
}

#[UseColumns(LogbookColumns::class)]
class Logbook extends Model
{
}

#[UseColumns(AirlineColumns::class)]
class Airline extends Model
{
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
        return $this->morphMany(Note::class, 'notable_type', 'notable_id');
    }

    /** @return HasOne<Sighting, $this> */
    public function latestSighting(): HasOne
    {
        return $this->hasOne(Sighting::class)->latestOfMany('seen_at');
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
}

#[UseColumns(SeatColumns::class)]
class Seat extends Pivot
{
}

#[UseColumns(AirlineColumns::class)]
class Carrier extends Model
{
    protected ?string $table = 'airlines';

    /** @return BelongsToMany<Traveler, $this> */
    #[Touches]
    public function frequentFlyers(): BelongsToMany
    {
        return $this->belongsToMany(Traveler::class, 'airline_passenger', 'airline_id', 'passenger_id');
    }
}

#[UseColumns(PassengerColumns::class)]
class Traveler extends Model
{
    protected ?string $table = 'passengers';

    /** @return BelongsToMany<Carrier, $this> */
    public function carriers(): BelongsToMany
    {
        return $this->belongsToMany(Carrier::class, 'airline_passenger', 'passenger_id', 'airline_id');
    }
}

#[UseColumns(NoteColumns::class)]
class Note extends Model
{
    /** @return MorphTo<Model, $this> */
    public function notable(): MorphTo
    {
        return $this->morphTo();
    }
}

#[UseColumns(TicketColumns::class)]
class Ticket extends Model
{
}

#[UseColumns(SightingColumns::class)]
class Sighting extends Model
{
}
