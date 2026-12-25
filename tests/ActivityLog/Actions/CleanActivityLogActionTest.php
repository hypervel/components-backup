<?php

declare(strict_types=1);

namespace Hypervel\Tests\ActivityLog\Actions;

use Carbon\CarbonImmutable as BaseCarbonImmutable;
use Hypervel\ActivityLog\Actions\CleanActivityLogAction;
use Hypervel\ActivityLog\Exceptions\InvalidConfiguration;
use Hypervel\ActivityLog\Models\Activity;
use Hypervel\ActivityLog\Models\Concerns\SharedActivityColumns;
use Hypervel\ActivityLog\Support\ActivityLogConfiguration;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Support\CarbonImmutable;
use Hypervel\Support\Facades\Schema;
use Hypervel\Tests\ActivityLog\TestCase;
use InvalidArgumentException;
use PDO;

use function array_filter;
use function array_map;
use function array_values;
use function preg_match;
use function range;
use function str_starts_with;
use function strtolower;
use function substr_count;

class CleanActivityLogActionTest extends TestCase
{
    /**
     * Freeze the cleanup cutoff.
     */
    protected function setUpInCoroutine(): void
    {
        parent::setUpInCoroutine();

        CarbonImmutable::setTestNow('2026-08-05 12:00:00');
    }

    /**
     * Reset the test clock and fixture database.
     */
    protected function tearDownInCoroutine(): void
    {
        try {
            CarbonImmutable::setTestNow(null);
        } finally {
            parent::tearDownInCoroutine();
        }
    }

    public function testDeletesOldActivitiesInBoundedBatches(): void
    {
        config()->set('activity-log.clean_batch_size', 2);

        foreach (range(1, 5) as $index) {
            Activity::query()->forceCreate([
                'description' => "old activity {$index}",
                'created_at' => CarbonImmutable::now()->subDays(30 + $index),
            ]);
        }

        Activity::query()->forceCreate([
            'description' => 'current activity',
            'created_at' => CarbonImmutable::now(),
        ]);

        $connection = (new Activity)->getConnection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();
        // The replica has not received the activities. Every cleanup page must read the writer.
        $replica = new PDO('sqlite::memory:');
        $replica->exec('create table activity_log (id integer, created_at text)');
        $previousReadPdo = $connection->getRawReadPdo();
        $connection->setReadPdo($replica);

        try {
            $this->assertSame(0, Activity::query()->count());
            $deleted = $this->action()->execute(30);
            $queries = $connection->getQueryLog();
        } finally {
            $connection->setReadPdo($previousReadPdo);
            $connection->disableQueryLog();
            $connection->flushQueryLog();
        }

        $selects = array_values(array_filter(
            $queries,
            static fn (array $query): bool => str_starts_with(
                strtolower($query['query']),
                'select "id" from "activity_log"',
            ),
        ));
        $deletes = array_values(array_filter(
            $queries,
            static fn (array $query): bool => str_starts_with(
                strtolower($query['query']),
                'delete from "activity_log"',
            ),
        ));

        $this->assertSame(5, $deleted);
        $this->assertCount(4, $selects);
        $this->assertCount(3, $deletes);
        $this->assertSame([2, 2, 1], array_map(
            function (array $query): int {
                $matched = preg_match(
                    '/"activity_log"\."id" in \(([^)]+)\)/',
                    strtolower($query['query']),
                    $matches,
                );

                $this->assertSame(1, $matched);

                return substr_count($matches[1], ',') + 1;
            },
            $deletes,
        ));
        $this->assertSame(['current activity'], Activity::query()->pluck('description')->all());
    }

    public function testDeletesOnlyTheRequestedLog(): void
    {
        foreach (['target', 'target', 'other'] as $logName) {
            Activity::query()->forceCreate([
                'log_name' => $logName,
                'description' => "{$logName} activity",
                'created_at' => CarbonImmutable::now()->subDays(31),
            ]);
        }

        $this->assertSame(2, $this->action()->execute(30, 'target'));
        $this->assertSame(['other'], Activity::query()->pluck('log_name')->all());
    }

    public function testKeepsActivitiesAtTheExactCutoff(): void
    {
        $cutoff = CarbonImmutable::now()->subDays(30);

        Activity::query()->forceCreate([
            'description' => 'before cutoff',
            'created_at' => $cutoff->subSecond(),
        ]);
        Activity::query()->forceCreate([
            'description' => 'at cutoff',
            'created_at' => $cutoff,
        ]);
        Activity::query()->forceCreate([
            'description' => 'after cutoff',
            'created_at' => $cutoff->addSecond(),
        ]);

        $this->assertSame(1, $this->action()->execute(30));
        $this->assertSame([
            'at cutoff',
            'after cutoff',
        ], Activity::query()->orderBy('id')->pluck('description')->all());
    }

    public function testSerializesTheCutoffWithTheConfiguredActivityModel(): void
    {
        config()->set('activity-log.activity_model', UnixDateCleanActivity::class);

        UnixDateCleanActivity::query()->forceCreate([
            'description' => 'old unix activity',
            'created_at' => CarbonImmutable::now()->subDays(31),
        ]);
        UnixDateCleanActivity::query()->forceCreate([
            'description' => 'current unix activity',
            'created_at' => CarbonImmutable::now(),
        ]);

        $this->assertSame(1, $this->action()->execute(30));
        $this->assertSame(
            ['current unix activity'],
            Activity::query()->pluck('description')->all(),
        );
    }

    public function testUsesTheConfiguredCreatedAtColumn(): void
    {
        Schema::create('renamed_activity_log', static function (Blueprint $table): void {
            $table->id();
            $table->string('log_name')->nullable();
            $table->text('description');
            $table->timestamp('logged_at')->nullable();
        });
        config()->set(
            'activity-log.activity_model',
            RenamedCreatedAtCleanActivity::class,
        );

        try {
            RenamedCreatedAtCleanActivity::query()->forceCreate([
                'description' => 'old renamed activity',
                'logged_at' => CarbonImmutable::now()->subDays(31),
            ]);
            RenamedCreatedAtCleanActivity::query()->forceCreate([
                'description' => 'current renamed activity',
                'logged_at' => CarbonImmutable::now(),
            ]);

            $this->assertSame(1, $this->action()->execute(30));
            $this->assertSame(
                ['current renamed activity'],
                RenamedCreatedAtCleanActivity::query()->pluck('description')->all(),
            );
        } finally {
            Schema::dropIfExists('renamed_activity_log');
        }
    }

    public function testKeylessActivitiesCanBeLoggedButCannotBeCleaned(): void
    {
        config()->set('activity-log.activity_model', KeylessCleanActivity::class);
        activity()->log('keyless activity');

        $this->assertSame('keyless activity', Activity::query()->value('description'));
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessage('Cleaning the activity log requires a primary key on [' . KeylessCleanActivity::class . '].');
        $this->action()->execute(30);
    }

    public function testRejectsAnActivityModelWithoutACreatedAtColumn(): void
    {
        config()->set(
            'activity-log.activity_model',
            CleanActivityWithoutCreatedAtColumn::class,
        );

        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessage(
            'The configured activity model [' . CleanActivityWithoutCreatedAtColumn::class
            . '] does not define a created-at column.',
        );

        $this->action()->execute(30);
    }

    public function testRespectsActivityModelGlobalScopes(): void
    {
        Activity::query()->forceCreate([
            'description' => 'visible old activity',
            'created_at' => CarbonImmutable::now()->subDays(31),
        ]);
        Activity::query()->forceCreate([
            'description' => 'protected old activity',
            'created_at' => CarbonImmutable::now()->subDays(31),
        ]);
        config()->set('activity-log.activity_model', ScopedCleanActivity::class);

        $this->assertSame(1, $this->action()->execute(30));
        $this->assertSame(
            ['protected old activity'],
            Activity::query()->pluck('description')->all(),
        );
    }

    public function testRechecksEligibilityBeforeDeletingASelectedRow(): void
    {
        config()->set('activity-log.clean_batch_size', 2);
        $rowThatBecomesCurrent = Activity::query()->forceCreate([
            'description' => 'becomes current',
            'created_at' => CarbonImmutable::now()->subDays(31),
        ]);
        Activity::query()->forceCreate([
            'description' => 'remains old',
            'created_at' => CarbonImmutable::now()->subDays(31),
        ]);

        $connection = (new Activity)->getConnection();
        $updated = false;
        $connection->beforeExecuting(function (string $query) use (
            &$updated,
            $rowThatBecomesCurrent,
        ): void {
            if ($updated || ! str_starts_with(strtolower($query), 'delete from "activity_log"')) {
                return;
            }

            $updated = true;
            Activity::query()
                ->whereKey($rowThatBecomesCurrent->getKey())
                ->update(['created_at' => CarbonImmutable::now()]);
        });

        try {
            $deleted = $this->action()->execute(30);
        } finally {
            $connection->clearBeforeExecutingCallbacks();
        }

        $this->assertTrue($updated);
        $this->assertSame(1, $deleted);
        $this->assertSame(['becomes current'], Activity::query()->pluck('description')->all());
    }

    public function testRejectsANonPositiveRetentionPeriod(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The maximum age in days must be at least 1.');

        $this->action()->execute(0);
    }

    /**
     * Resolve a fresh cleanup action.
     */
    protected function action(): CleanActivityLogAction
    {
        return $this->app
            ->make(ActivityLogConfiguration::class)
            ->cleanActivityLogAction();
    }
}

class ScopedCleanActivity extends Activity
{
    /**
     * Register the cleanup visibility scope.
     */
    protected static function booted(): void
    {
        parent::booted();

        static::addGlobalScope(
            'protected activity',
            static fn (Builder $query): Builder => $query->where(
                'description',
                '!=',
                'protected old activity',
            ),
        );
    }
}

class UnixDateCleanActivity extends Activity
{
    protected ?string $dateFormat = 'U';
}

#[UseColumns(RenamedCreatedAtCleanActivityColumns::class)]
class RenamedCreatedAtCleanActivity extends Activity
{
    protected ?string $table = 'renamed_activity_log';
}

class RenamedCreatedAtCleanActivityColumns extends Columns
{
    use SharedActivityColumns;

    #[PrimaryKey]
    public int $id;

    #[CreatedAt]
    public ?BaseCarbonImmutable $logged_at;
}

#[UseColumns(CleanActivityWithoutCreatedAtColumnColumns::class)]
class CleanActivityWithoutCreatedAtColumn extends Activity
{
}

class CleanActivityWithoutCreatedAtColumnColumns extends Columns
{
    use SharedActivityColumns;

    #[PrimaryKey]
    public int $id;
}

#[UseColumns(KeylessCleanActivityColumns::class)]
class KeylessCleanActivity extends Activity
{
}

class KeylessCleanActivityColumns extends Columns
{
    use SharedActivityColumns;

    #[CreatedAt]
    public ?BaseCarbonImmutable $created_at;

    #[UpdatedAt]
    public ?BaseCarbonImmutable $updated_at;
}
