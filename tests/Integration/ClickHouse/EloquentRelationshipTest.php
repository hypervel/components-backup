<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\ClickHouse;

use Hypervel\ClickHouse\Eloquent\Model;
use Hypervel\ClickHouse\Facades\ClickHouse;
use Hypervel\Database\Eloquent\Attributes\UseFactory;
use Hypervel\Database\Eloquent\Casts\Attribute;
use Hypervel\Database\Eloquent\Factories\Factory;
use Hypervel\Database\Eloquent\Factories\HasFactory;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Database\Eloquent\Relations\BelongsToMany;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Support\Facades\Event;

use function array_keys;
use function array_reverse;
use function strtolower;
use function strtoupper;

class EloquentRelationshipTest extends TestCase
{
    public function testFactoriesRelationshipsAndEagerLoadingUseNativePersistence(): void
    {
        $connection = ClickHouse::connection();
        $tables = [
            'eloquent_relationship_services' => 'id String, name String',
            'eloquent_relationship_events' => 'id String, service_id String, name String, tags Array(String)',
            'eloquent_relationship_labels' => 'id String, name String',
            'eloquent_relationship_event_labels' => 'event_id String, label_id String, source String',
        ];
        $created = [];
        Event::listen('eloquent.created: ' . RelationshipClickHouseEvent::class, function (RelationshipClickHouseEvent $event) use (&$created): void {
            $created[] = $event->id;
        });

        try {
            foreach ($tables as $table => $columns) {
                $identifier = $connection->getQueryGrammar()->wrapIdentifier($table);
                $connection->statement("CREATE TABLE {$identifier} ({$columns}) ENGINE = MergeTree ORDER BY tuple()");
            }

            $service = RelationshipClickHouseService::create(['id' => 'api', 'name' => 'API']);
            $events = RelationshipClickHouseEvent::factory()->count(2)->for($service, 'service')
                ->sequence(['id' => 'first'], ['id' => 'second'])->create();

            $this->assertSame(['first', 'second'], $events->modelKeys());
            $this->assertSame(['first', 'second'], $created);
            $this->assertSame(['api', 'api'], $events->pluck('service_id')->all());
            $this->assertSame(['production'], $events->first()->tags);
            $this->assertSame('REQUEST', $events->first()->name);
            $this->assertSame('request', $connection->table('eloquent_relationship_events')->where('id', 'first')->value('name'));

            $third = $service->events()->create(['id' => 'third', 'name' => 'THIRD', 'tags' => ['worker']]);
            $this->assertSame('api', $third->service_id);
            $this->assertSame(['first', 'second', 'third'], $created);
            $this->assertSame('API', $third->service->name);
            $this->assertSame('clickhouse', $third->service->getConnectionName());

            $connection->enableQueryLog();
            $result = RelationshipClickHouseService::query()->with(['events' => fn ($query) => $query->orderBy('id')])->result();
            $this->assertCount(2, $connection->getQueryLog());
            $loaded = $result->rows()->sole();
            $this->assertTrue($loaded->relationLoaded('events'));
            $this->assertSame(['first', 'second', 'third'], $loaded->events->modelKeys());
            $this->assertInstanceOf(RelationshipClickHouseEvent::class, $loaded->events->first());
            $this->assertSame('api', $loaded->toArray()['events'][0]['service_id']);
            $this->assertNotEmpty($result->columns());
            $connection->disableQueryLog();
            $connection->flushQueryLog();

            $label = $third->labels()->create(['id' => 'error', 'name' => 'Error'], ['source' => 'manual']);
            $third->labels()->attach($label, ['source' => 'import']);
            $labels = $third->labels()->orderByPivot('source')->get();
            $this->assertSame(['error', 'error'], $labels->modelKeys());
            $this->assertSame(['import', 'manual'], $labels->pluck('pivot.source')->all());
            $this->assertSame('third', $labels->first()->pivot->event_id);
            $this->assertSame(0, $third->labels()->detach($label));
            $this->assertSame(0, $third->labels()->count());
            $this->assertSame(1, RelationshipClickHouseLabel::count());

            $connection->enableQueryLog();
            $stream = RelationshipClickHouseEvent::query()->with('service')->orderBy('id')->stream();
            foreach ($stream as $event) {
                $this->assertInstanceOf(RelationshipClickHouseEvent::class, $event);
                $this->assertFalse($event->relationLoaded('service'));
            }
            $this->assertTrue($stream->completed());
            $this->assertCount(1, $connection->getQueryLog());
        } finally {
            $connection->disableQueryLog();
            $connection->flushQueryLog();
            foreach (array_reverse(array_keys($tables)) as $table) {
                $identifier = $connection->getQueryGrammar()->wrapIdentifier($table);
                $connection->statement("DROP TABLE IF EXISTS {$identifier} SYNC");
            }
        }
    }

    public function testRelationshipsUseDateKeysWithMicroseconds(): void
    {
        $connection = ClickHouse::connection();
        $options = 'ENGINE = MergeTree ORDER BY tuple() SETTINGS enable_block_number_column = 1, enable_block_offset_column = 1';
        $tables = [
            'eloquent_relationship_shifts' => "id String, starts_at DateTime64(6, 'UTC')",
            'eloquent_relationship_bookings' => "id String, shift_starts_at DateTime64(6, 'UTC')",
            'eloquent_relationship_planners' => 'id String',
            'eloquent_relationship_planner_shift' => "planner_id String, shift_starts_at DateTime64(6, 'UTC'), note Nullable(String)",
        ];

        try {
            foreach ($tables as $table => $columns) {
                $connection->statement("CREATE TABLE {$table} ({$columns}) {$options}");
            }

            $planner = RelationshipClickHousePlanner::create(['id' => 'planner']);

            foreach (['first' => '2026-01-01 09:00:00', 'second' => '2026-01-01 09:00:00.5'] as $id => $time) {
                $shift = RelationshipClickHouseShift::create(['id' => $id, 'starts_at' => $time]);
                $shift->bookings()->create(['id' => $id]);
                $planner->shifts()->attach($shift, ['note' => $id]);
            }

            $shifts = RelationshipClickHouseShift::with(['bookings', 'planners'])->orderBy('id')->get();
            $this->assertSame([['first'], ['second']], $shifts->map(fn (RelationshipClickHouseShift $shift): array => $shift->bookings->modelKeys())->all());
            $this->assertSame([1, 1], $shifts->map(fn (RelationshipClickHouseShift $shift): int => $shift->planners->count())->all());
            $this->assertSame(['first', 'second'], RelationshipClickHouseBooking::with('shift')->orderBy('id')->get()->pluck('shift.id')->all());
            $this->assertSame(['second'], RelationshipClickHouseBooking::whereBelongsTo($shifts[1], 'shift')->pluck('id')->all());

            $notes = fn (): array => $connection->table('eloquent_relationship_planner_shift')->orderBy('shift_starts_at')->pluck('note')->all();
            $this->assertSame(['attached' => [], 'detached' => [], 'updated' => []], $planner->shifts()->sync($shifts));

            $planner->shifts()->updateExistingPivot($shifts[1], ['note' => 'updated']);
            $this->assertSame(['first', 'updated'], $notes());

            $planner->shifts()->detach($shifts[1]);
            $this->assertSame(['first'], $notes());
        } finally {
            foreach (array_keys($tables) as $table) {
                $connection->statement("DROP TABLE IF EXISTS {$table} SYNC");
            }
        }
    }
}

class RelationshipClickHouseService extends Model
{
    public bool $timestamps = false;

    protected ?string $table = 'eloquent_relationship_services';

    protected array $guarded = [];

    public function events(): HasMany
    {
        return $this->hasMany(RelationshipClickHouseEvent::class, 'service_id');
    }
}

#[UseFactory(RelationshipClickHouseEventFactory::class)]
class RelationshipClickHouseEvent extends Model
{
    use HasFactory;

    public bool $timestamps = false;

    protected ?string $table = 'eloquent_relationship_events';

    protected array $guarded = [];

    public function service(): BelongsTo
    {
        return $this->belongsTo(RelationshipClickHouseService::class, 'service_id');
    }

    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(RelationshipClickHouseLabel::class, 'eloquent_relationship_event_labels', 'event_id', 'label_id')->withPivot('source');
    }

    protected function name(): Attribute
    {
        return Attribute::make(
            get: static fn (string $value): string => strtoupper($value),
            set: static fn (string $value): string => strtolower($value),
        );
    }
}

class RelationshipClickHouseLabel extends Model
{
    public bool $timestamps = false;

    protected ?string $table = 'eloquent_relationship_labels';

    protected array $guarded = [];
}

class RelationshipClickHouseShift extends Model
{
    public bool $timestamps = false;

    protected ?string $table = 'eloquent_relationship_shifts';

    protected array $casts = ['starts_at' => 'datetime'];

    protected array $guarded = [];

    public function bookings(): HasMany
    {
        return $this->hasMany(RelationshipClickHouseBooking::class, 'shift_starts_at', 'starts_at');
    }

    public function planners(): BelongsToMany
    {
        return $this->belongsToMany(RelationshipClickHousePlanner::class, 'eloquent_relationship_planner_shift', 'shift_starts_at', 'planner_id', 'starts_at');
    }
}

class RelationshipClickHouseBooking extends Model
{
    public bool $timestamps = false;

    protected ?string $table = 'eloquent_relationship_bookings';

    protected array $guarded = [];

    public function shift(): BelongsTo
    {
        return $this->belongsTo(RelationshipClickHouseShift::class, 'shift_starts_at', 'starts_at');
    }
}

class RelationshipClickHousePlanner extends Model
{
    public bool $timestamps = false;

    protected ?string $table = 'eloquent_relationship_planners';

    protected array $guarded = [];

    public function shifts(): BelongsToMany
    {
        return $this->belongsToMany(RelationshipClickHouseShift::class, 'eloquent_relationship_planner_shift', 'planner_id', 'shift_starts_at', 'id', 'starts_at');
    }
}

class RelationshipClickHouseEventFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => 'REQUEST', 'tags' => ['production']];
    }
}
