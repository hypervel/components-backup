<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Database\EloquentDateKeyTest;

use DateTimeImmutable;
use DateTimeInterface;
use Hypervel\Database\Eloquent\Collection;
use Hypervel\Database\Eloquent\Factories\Factory;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Database\Eloquent\Relations\BelongsToMany;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Database\Eloquent\Relations\HasManyThrough;
use Hypervel\Database\Eloquent\Relations\HasOneThrough;
use Hypervel\Database\Eloquent\Relations\MorphTo;
use Hypervel\Database\Eloquent\Relations\Pivot;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Support\CarbonImmutable;
use Hypervel\Support\Facades\DB;
use Hypervel\Support\Facades\Schema;
use Hypervel\Testbench\Attributes\RequiresDatabase;
use Hypervel\Testbench\Attributes\WithConfig;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use UnitEnum;

use function array_map;

class EloquentDateKeyTest extends DatabaseTestCase
{
    protected const array UNCHANGED = ['attached' => [], 'detached' => [], 'updated' => []];

    protected function afterRefreshingDatabase(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->dateTime('starts_at', 6);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->dateTime('shift_starts_at', 6);
        });
    }

    public function testDateKeysMatchWhateverTextFormatDatesHave(): void
    {
        CarbonImmutable::setToStringFormat('Y-m-d');
        $this->createPlannerTables();

        $shifts = $this->createShifts(Shift::class, '2026-01-01 09:00:00', '2026-01-01 18:00:00');
        $bookings = $shifts->map(fn (Shift $shift): Booking => $shift->bookings()->create());

        $this->assertTrue($bookings[1]->shift()->is($shifts[1]));
        $this->assertFalse($bookings[1]->shift()->is($shifts[0]));
        $this->assertSame($shifts[1]->id, $bookings[1]->shift?->id);
        $this->assertSame([1, 2], $this->ownerIds(Booking::class, 'shift'));
        $this->assertSame([[1], [2]], $this->relatedIds(Shift::class, 'bookings'));

        $relation = Planner::create()->shifts();
        $relation->attach($shifts[0]);

        $this->assertSame(self::UNCHANGED, $relation->sync([$shifts[0]]));
        $this->assertSame([$shifts[0]->id], $relation->pluck('shifts.id')->all());
    }

    public function testDayKeysMatchWithAndWithoutATime(): void
    {
        Schema::create('days', function (Blueprint $table) {
            $table->id();
            $table->date('date');
        });

        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->date('day_date');
        });

        Schema::create('planners', function (Blueprint $table) {
            $table->id();
        });

        Schema::create('day_planner', function (Blueprint $table) {
            $table->foreignId('planner_id');
            $table->date('day_date');
            $table->string('note')->nullable();
        });

        $planner = Planner::create();
        $notes = fn (): array => DB::table('day_planner')->orderBy('day_date')->pluck('note')->all();

        DB::table('days')->insert(['date' => '2026-01-01']);
        DB::table('visits')->insert(['day_date' => '2026-01-01']);
        DB::table('day_planner')->insert(['planner_id' => $planner->id, 'day_date' => '2026-01-01', 'note' => 'first']);

        // The new model holds "2026-01-02 00:00:00", but most databases return "2026-01-02".
        $new = Day::create(['date' => '2026-01-02']);
        $new->visits()->create();
        $planner->days()->attach($new, ['note' => 'second']);

        $this->assertSame([2], $new->load('visits')->visits->modelKeys());
        $this->assertSame([1, 2], $this->ownerIds(Visit::class, 'day'));
        $this->assertSame([[1], [2]], $this->relatedIds(Day::class, 'visits'));
        $this->assertSame([[1], [1]], $this->relatedIds(Day::class, 'planners'));

        // Loaded copies of the same day get the same visits.
        $this->assertSame([[2], [2]], (new Collection([$new, Day::find(2)]))->load('visits')->map(fn (Day $day): array => $day->visits->modelKeys())->all());

        $this->assertSame(self::UNCHANGED, $planner->days()->sync([Day::find(1), $new]));
        $this->assertSame(self::UNCHANGED, $planner->days()->sync([...Day::all(), $new]));
        $this->assertSame(['first', 'second'], $notes());

        // Two copies of a day are still one link.
        $planner->days()->toggle([Day::find(2), $new]);
        $this->assertSame(['first'], $notes());
        $planner->days()->toggle([Day::find(2), $new]);
        $this->assertSame(['first', null], $notes());
    }

    public function testKeysWithMicrosecondsStaySeparate(): void
    {
        $this->createPlannerTables();

        [$first, $second] = $this->createShifts(PreciseShift::class, '2026-01-01 09:00:00', '2026-01-01 09:00:00.5');
        [$firstBooking, $secondBooking] = [$first->bookings()->create(), $second->bookings()->create()];

        $this->assertSame([1, 2], $this->ownerIds(PreciseBooking::class, 'shift'));
        $this->assertSame([[1], [2]], $this->relatedIds(PreciseShift::class, 'bookings'));
        $this->assertTrue($secondBooking->shift()->is($second));
        $this->assertFalse($secondBooking->shift()->is($first));
        $this->assertSame([2], PreciseBooking::whereBelongsTo($second, 'shift')->pluck('id')->all());

        $relation = Planner::create()->preciseShifts();
        $relation->attach([$first, $second]);
        $relation->updateExistingPivot($second, ['note' => 'second']);

        $this->assertSame(self::UNCHANGED, $relation->sync([$first, $second]));
        $this->assertSame(self::UNCHANGED, $relation->sync([$first->starts_at, $second->starts_at]));
        $this->assertSame([null, 'second'], $this->notes());

        // The string type of a primary key doesn't rule out dates.
        Planner::first()->belongsToMany(KeyedShift::class, 'planner_shift', 'planner_id', 'shift_starts_at')->updateExistingPivot($second->starts_at, ['note' => 'keyed']);
        $this->assertSame([null, 'keyed'], $this->notes());

        $this->assertSame(1, $relation->detach($second->starts_at));
        $this->assertSame([null], $this->notes());

        $this->assertSame(1, $second->bookings()->delete());
        $this->assertSame([$firstBooking->id], PreciseBooking::pluck('id')->all());
    }

    public function testADateThatTheKeyFormatCannotHoldChangesNoLinks(): void
    {
        $this->createPlannerTables();

        $shift = $this->createShifts(Shift::class, '2026-01-01 09:00:00')->first();
        $relation = Planner::create()->shifts();
        $relation->attach($shift, ['note' => 'kept']);

        foreach (['attach', 'detach', 'sync', 'toggle'] as $method) {
            try {
                $relation->{$method}([$shift, $shift->starts_at->addMilliseconds(500)]);

                $this->fail('A date with a fraction must not be shortened to the key of another shift.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('does not fit the date format [Y-m-d H:i:s] of [' . Shift::class . ']', $exception->getMessage());
            }

            $this->assertSame(['kept'], $this->notes());
        }
    }

    public function testSyncingDatesRequiresADateCast(): void
    {
        $this->createPlannerTables();
        $this->createShifts(PlainShift::class, '2026-01-01 09:00:00.000000');

        $date = PreciseShift::first()->starts_at;
        $planner = Planner::create();
        $relation = $planner->belongsToMany(PlainShift::class, 'planner_shift', 'planner_id', 'shift_starts_at', 'id', 'starts_at');
        $keyed = $planner->belongsToMany(KeyedShift::class, 'planner_shift', 'planner_id', 'shift_starts_at');
        $relation->attach($date, ['note' => 'kept']);

        // A new model without the cast still holds the date that it was given.
        $cases = [
            [$relation, $date],
            [$relation, new PlainShift(['starts_at' => $date])],
            [$keyed, new KeyedShift(['starts_at' => $date])],
        ];

        foreach ($cases as [$shifts, $id]) {
            $calls = [
                fn () => $shifts->sync([$id]),
                fn () => $shifts->syncWithPivotValues([$id], ['note' => 'changed']),
                fn () => $shifts->toggle($id),
            ];

            foreach ($calls as $call) {
                try {
                    $call();

                    $this->fail('A date must not be compared with text that nothing declares as a date.');
                } catch (InvalidArgumentException $exception) {
                    $this->assertStringContainsString('unless [' . $shifts->getRelated()::class . '] or its pivot model casts the key to a date', $exception->getMessage());
                }

                $this->assertSame(['kept'], $this->notes());
            }
        }

        $this->assertSame(self::UNCHANGED, $relation->sync(PlainShift::withCasts(['starts_at' => 'datetime'])->get()));
        $this->assertSame(1, $relation->detach($date));
    }

    #[RequiresDatabase('sqlite')]
    public function testSqliteKeysOfTheSameTimeAtDifferentOffsetsStaySeparate(): void
    {
        $this->createPlannerTables();

        [$first, $second] = $this->createShifts(OffsetShift::class, new DateTimeImmutable('2026-01-01 09:00:00+02:00'), new DateTimeImmutable('2026-01-01 07:00:00+00:00'));
        $booking = $first->bookings()->create();

        $this->assertSame([[$booking->id], []], $this->relatedIds(OffsetShift::class, 'bookings'));
        $this->assertTrue($booking->shift()->is($first));
        $this->assertFalse($booking->shift()->is($second));

        $relation = Planner::create()->offsetShifts();
        $relation->attach($first, ['note' => 'first']);
        $relation->toggle([$second]);

        $this->assertSame([null, 'first'], $this->notes());

        $relation->sync([$second]);

        $this->assertSame([null], $this->notes());
    }

    #[TestWith([PreciseShift::class, 'plainBookings', PlainBooking::class, 'shift'])]
    #[TestWith([PlainShift::class, 'bookings', PreciseBooking::class, 'plainShift'])]
    public function testOneModelCanDeclareTheDate(string $shift, string $bookings, string $booking, string $owner): void
    {
        $shifts = $this->createShifts($shift, '2026-01-01 09:00:00.000000', '2026-01-01 09:00:00.500000');

        $shifts->each(fn (Model $shift) => $shift->{$bookings}()->create());
        $shifts->load($bookings);

        $this->assertSame([[1], [2]], $shifts->map(fn (Model $shift): array => $shift->{$bookings}->modelKeys())->all());
        $this->assertSame([[1], [2]], $this->relatedIds($shift, $bookings));
        $this->assertSame([1, 2], $this->ownerIds($booking, $owner));

        // A query can add the cast to only some of the models.
        $mixed = new Collection([$shift::find(1), $shift::withCasts(['starts_at' => 'datetime'])->find(2)]);

        $this->assertSame([[1], [2]], $mixed->load($bookings)->map(fn (Model $shift): array => $shift->{$bookings}->modelKeys())->all());
        $this->assertFalse($booking::find(1)->{$owner}()->is($mixed[1]));
    }

    public function testADateWithoutACastMatchesTheTextItWasStoredAs(): void
    {
        $this->createShifts(UncastShift::class, '2026-01-01 09:00:00');

        // The connection stores this date in whole seconds, but the new model keeps the fraction.
        $new = UncastShift::create(['starts_at' => new DateTimeImmutable('2026-01-01 18:00:00.25')]);

        $this->assertSame([], $new->load('bookings')->bookings->all());

        $shifts = new Collection([UncastShift::find(1), $new]);
        $shifts->each(fn (UncastShift $shift) => $shift->bookings()->create());

        $this->assertSame([[1], [2]], $shifts->load('bookings')->map(fn (UncastShift $shift): array => $shift->bookings->modelKeys())->all());
        $this->assertSame([2], $new->bookings()->pluck('id')->all());
        $this->assertTrue(Booking::find(2)->uncastShift()->is($new));

        // Children that can hold the fraction still get the key that the database has.
        $new = PlainShift::create(['starts_at' => new DateTimeImmutable('2026-01-02 09:00:00.25')]);

        foreach ([$new->bookings()->create(), BookingFactory::new()->useModel(PreciseBooking::class)->for($new, 'plainShift')->create()] as $booking) {
            $this->assertSame('2026-01-02 09:00:00.000000', $booking->getAttributes()['shift_starts_at']);
        }
    }

    public function testThroughRelationsMatchDates(): void
    {
        Schema::create('guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id');
        });

        $shifts = $this->createShifts(PlainShift::class, '2026-01-01 09:00:00.000000', '2026-01-01 09:00:00.500000');
        $shifts->each(fn (PlainShift $shift) => Guest::create(['booking_id' => $shift->bookings()->create()->id]));
        $shifts->load(['guests', 'guest']);

        $this->assertSame([[1], [2]], $shifts->map(fn (PlainShift $shift): array => $shift->guests->modelKeys())->all());
        $this->assertSame([1, 2], $shifts->pluck('guest.id')->all());
    }

    public function testACustomPivotCanDeclareTheDate(): void
    {
        $this->createPlannerTables();

        $shifts = $this->createShifts(PlainShift::class, '2026-01-01 09:00:00.000000', '2026-01-01 09:00:00.500000');
        $relation = Planner::create()->plainShifts();
        $relation->attach($shifts, ['note' => 'kept']);

        $this->assertSame(self::UNCHANGED, $relation->sync($shifts));
        $this->assertSame(self::UNCHANGED, $relation->sync(PreciseShift::pluck('starts_at')));
        $this->assertSame(['kept', 'kept'], $this->notes());
        // A model that isn't saved has only its date.
        $this->assertSame(1, $relation->detach(new PlainShift(['starts_at' => PreciseShift::find(2)->starts_at])));
        $this->assertSame([[1], []], $this->relatedIds(PlainShift::class, 'planners'));
    }

    public function testEachChildStoresTheKeyOfItsOwner(): void
    {
        $this->createShifts(PreciseShift::class, '2026-01-01 09:00:00', '2026-01-01 09:00:00.5');

        // An accessor can return a date without a cast.
        $second = AccessorShift::find(2);
        $second->bookings()->create();
        (new TypedBooking)->accessorShift()->associate($second)->save();

        // One factory can create children that store dates in different ways.
        $factory = BookingFactory::new()->for($second, 'accessorShift');
        $factory->create();
        $factory->useModel(TypedBooking::class)->create();

        $second->bookings()->upsert([['id' => 5]], 'id');

        $this->assertSame([2, 2, 2, 2, 2], $this->ownerIds(PlainBooking::class, 'shift'));
    }

    public function testMorphToMatchesADateByItsOwnerKey(): void
    {
        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->string('notable_type');
            $table->dateTime('notable_starts_at', 6);
        });

        [$first, $second] = $this->createShifts(PreciseShift::class, '2026-01-01 09:00:00', '2026-01-01 09:00:00.5');

        (new Note)->notable()->associate($first)->save();
        NoteFactory::new()->for($second, 'notable')->create();
        (new Note)->notable()->associate(AccessorShift::find(2))->save();

        $this->assertSame([1, 2, 2], $this->ownerIds(Note::class, 'notable'));
        $this->assertSame([2], Note::whereMorphedTo('notable', $second)->pluck('id')->all());
    }

    public function testMorphToMatchesADatePrimaryKey(): void
    {
        Schema::create('days', function (Blueprint $table) {
            $table->date('date')->primary();
        });

        Schema::create('day_notes', function (Blueprint $table) {
            $table->id();
            $table->string('notable_type');
            $table->string('notable_id');
        });

        // The note stores "2026-01-02 00:00:00", but most databases return the day as "2026-01-02".
        (new DayNote)->notable()->associate(KeyedDay::create(['date' => '2026-01-02 00:00:00']))->save();

        $this->assertTrue(KeyedDay::first()->is(DayNote::with('notable')->first()->notable));
    }

    public function testMorphToReadsDatesOnlyForTheTypesThatHaveThem(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->string('starts_at');
        });

        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->string('notable_type');
            $table->string('notable_starts_at');
        });

        $notes = new Collection;

        // The first note still holds the date object that it was given.
        foreach ([Shift::create(['starts_at' => '2026-01-01 09:00:00']), Holiday::create(['starts_at' => 'easter'])] as $owner) {
            ($note = new Note)->notable()->associate($owner)->save();
            $notes->push($note->unsetRelation('notable'));
        }

        $notes->push(Note::create(['notable_type' => Holiday::class, 'notable_starts_at' => 'removed']));

        $this->assertSame([Shift::class, Holiday::class, null], $notes->load('notable')->map(fn (Note $note): ?string => $note->notable === null ? null : $note->notable::class)->all());
    }

    #[RequiresDatabase(['mysql', 'mariadb', 'pgsql'])]
    #[WithConfig('database.connections.other', ['driver' => 'sqlite', 'database' => ':memory:'])]
    public function testDateKeysWorkAcrossDatabases(): void
    {
        Schema::connection('other')->create('bookings', function (Blueprint $table) {
            $table->id();
            $table->dateTime('shift_starts_at');
        });

        [$first, $second] = $this->createShifts(PreciseShift::class, '2026-01-01 09:00:00', '2026-01-01 09:00:00.5')->map->fresh();
        $booking = $first->otherBookings()->create();

        $this->assertSame([$booking->id], $first->otherBookings->modelKeys());
        $this->assertSame([[$booking->id], []], $this->relatedIds(PreciseShift::class, 'otherBookings'));

        // The fraction must not be lost on the way to the other database.
        $this->assertSame(0, $second->otherBookings()->delete());
        $this->assertSame(1, $first->otherBookings()->delete());
    }

    private function createPlannerTables(): void
    {
        Schema::create('planners', function (Blueprint $table) {
            $table->id();
        });

        Schema::create('planner_shift', function (Blueprint $table) {
            $table->foreignId('planner_id');
            $table->dateTime('shift_starts_at', 6);
            $table->string('note')->nullable();
        });
    }

    /**
     * @return Collection<int, covariant Model>
     */
    private function createShifts(string $model, DateTimeInterface|string ...$times): Collection
    {
        return (new $model)->newCollection(array_map(fn (DateTimeInterface|string $time): Model => $model::create(['starts_at' => $time]), $times));
    }

    private function ownerIds(string $model, string $relation): array
    {
        return $model::with($relation)->orderBy('id')->get()->pluck("{$relation}.id")->all();
    }

    private function relatedIds(string $model, string $relation): array
    {
        return $model::with($relation)->orderBy('id')->get()->map(fn (Model $model): array => $model->{$relation}->modelKeys())->all();
    }

    private function notes(): array
    {
        return DB::table('planner_shift')->orderBy('shift_starts_at')->pluck('note')->all();
    }
}

class Shift extends Model
{
    public bool $timestamps = false;

    protected ?string $table = 'shifts';

    protected array $casts = ['starts_at' => 'datetime'];

    protected array $guarded = [];

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'shift_starts_at', 'starts_at');
    }
}

class UncastShift extends Shift
{
    protected array $casts = [];
}

class PreciseShift extends Shift
{
    protected ?string $dateFormat = 'Y-m-d H:i:s.u';

    public function bookings(): HasMany
    {
        return $this->hasMany(PreciseBooking::class, 'shift_starts_at', 'starts_at');
    }

    public function plainBookings(): HasMany
    {
        return $this->hasMany(PlainBooking::class, 'shift_starts_at', 'starts_at');
    }

    public function otherBookings(): HasMany
    {
        return $this->hasMany(OtherBooking::class, 'shift_starts_at', 'starts_at');
    }
}

class OffsetShift extends Shift
{
    protected ?string $dateFormat = 'Y-m-d H:i:sP';

    public function bookings(): HasMany
    {
        return $this->hasMany(OffsetBooking::class, 'shift_starts_at', 'starts_at');
    }
}

class PlainShift extends PreciseShift
{
    protected array $casts = [];

    public function guests(): HasManyThrough
    {
        return $this->hasManyThrough(Guest::class, PreciseBooking::class, 'shift_starts_at', 'booking_id', 'starts_at');
    }

    public function guest(): HasOneThrough
    {
        return $this->hasOneThrough(Guest::class, PreciseBooking::class, 'shift_starts_at', 'booking_id', 'starts_at');
    }

    public function planners(): BelongsToMany
    {
        return $this->belongsToMany(Planner::class, 'planner_shift', 'shift_starts_at', 'planner_id', 'starts_at')->using(PlannerShift::class);
    }
}

class KeyedShift extends PlainShift
{
    protected ?string $primaryKey = 'starts_at';

    public bool $incrementing = false;

    protected string $keyType = 'string';
}

class AccessorShift extends PlainShift
{
    public function bookings(): HasMany
    {
        return $this->plainBookings();
    }

    public function getStartsAtAttribute(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value);
    }
}

class Booking extends Model
{
    public bool $timestamps = false;

    protected ?string $table = 'bookings';

    protected array $casts = ['shift_starts_at' => 'datetime'];

    protected array $guarded = [];

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_starts_at', 'starts_at');
    }

    public function uncastShift(): BelongsTo
    {
        return $this->belongsTo(UncastShift::class, 'shift_starts_at', 'starts_at');
    }
}

class PreciseBooking extends Booking
{
    protected ?string $dateFormat = 'Y-m-d H:i:s.u';

    public function shift(): BelongsTo
    {
        return $this->belongsTo(PreciseShift::class, 'shift_starts_at', 'starts_at');
    }

    public function plainShift(): BelongsTo
    {
        return $this->belongsTo(PlainShift::class, 'shift_starts_at', 'starts_at');
    }
}

class OffsetBooking extends Booking
{
    protected ?string $dateFormat = 'Y-m-d H:i:sP';

    public function shift(): BelongsTo
    {
        return $this->belongsTo(OffsetShift::class, 'shift_starts_at', 'starts_at');
    }
}

class PlainBooking extends PreciseBooking
{
    protected array $casts = [];

    // A date set on a column without a cast is stored in the format of the connection.
    protected ?string $dateFormat = null;

    public function accessorShift(): BelongsTo
    {
        return $this->belongsTo(AccessorShift::class, 'shift_starts_at', 'starts_at');
    }
}

class TypedBooking extends PlainBooking
{
    public function setShiftStartsAtAttribute(DateTimeInterface $value): void
    {
        $this->attributes['shift_starts_at'] = $value->format('Y-m-d H:i:s.u');
    }
}

class OtherBooking extends PlainBooking
{
    protected UnitEnum|string|null $connection = 'other';
}

class Guest extends Model
{
    public bool $timestamps = false;

    protected array $guarded = [];
}

class BookingFactory extends Factory
{
    protected ?string $model = PlainBooking::class;

    public function definition(): array
    {
        return [];
    }
}

class Day extends Model
{
    public bool $timestamps = false;

    protected array $casts = ['date' => 'date'];

    protected array $guarded = [];

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class, 'day_date', 'date');
    }

    public function planners(): BelongsToMany
    {
        return $this->belongsToMany(Planner::class, 'day_planner', 'day_date', 'planner_id', 'date');
    }
}

class Visit extends Model
{
    public bool $timestamps = false;

    protected array $casts = ['day_date' => 'date'];

    protected array $guarded = [];

    public function day(): BelongsTo
    {
        return $this->belongsTo(Day::class, 'day_date', 'date');
    }
}

class Note extends Model
{
    public bool $timestamps = false;

    protected array $guarded = [];

    public function notable(): MorphTo
    {
        return $this->morphTo('notable', 'notable_type', 'notable_starts_at', 'starts_at');
    }
}

class NoteFactory extends Factory
{
    protected ?string $model = Note::class;

    public function definition(): array
    {
        return [];
    }
}

class KeyedDay extends Day
{
    protected ?string $table = 'days';

    protected ?string $primaryKey = 'date';

    public bool $incrementing = false;

    protected string $keyType = 'string';

    protected array $casts = [];
}

class Holiday extends Model
{
    public bool $timestamps = false;

    protected array $guarded = [];
}

class DayNote extends Model
{
    public bool $timestamps = false;

    protected array $casts = ['notable_id' => 'date'];

    protected array $guarded = [];

    public function notable(): MorphTo
    {
        return $this->morphTo();
    }
}

class Planner extends Model
{
    public bool $timestamps = false;

    protected array $guarded = [];

    public function days(): BelongsToMany
    {
        return $this->belongsToMany(Day::class, 'day_planner', 'planner_id', 'day_date', 'id', 'date');
    }

    public function shifts(): BelongsToMany
    {
        return $this->belongsToMany(Shift::class, 'planner_shift', 'planner_id', 'shift_starts_at', 'id', 'starts_at');
    }

    public function preciseShifts(): BelongsToMany
    {
        return $this->belongsToMany(PreciseShift::class, 'planner_shift', 'planner_id', 'shift_starts_at', 'id', 'starts_at');
    }

    public function offsetShifts(): BelongsToMany
    {
        return $this->belongsToMany(OffsetShift::class, 'planner_shift', 'planner_id', 'shift_starts_at', 'id', 'starts_at');
    }

    public function plainShifts(): BelongsToMany
    {
        return $this->belongsToMany(PlainShift::class, 'planner_shift', 'planner_id', 'shift_starts_at', 'id', 'starts_at')->using(PlannerShift::class);
    }
}

class PlannerShift extends Pivot
{
    public bool $timestamps = false;

    protected ?string $table = 'planner_shift';

    protected ?string $dateFormat = 'Y-m-d H:i:s.u';

    protected array $casts = ['shift_starts_at' => 'datetime'];
}
