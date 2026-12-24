<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Database\Eloquent;

use Closure;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\SoftDeletes;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Support\Facades\Schema;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class EventsTest extends DatabaseTestCase
{
    protected function afterRefreshingDatabase(): void
    {
        Schema::create('tmp_users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    protected function setUp(): void
    {
        parent::setUp();

        EventsTestUser::$eventLog = [];
    }

    public function testBasicModelCanBeCreatedAndRetrieved(): void
    {
        $user = EventsTestUser::create([
            'name' => 'John Doe',
            'email' => 'john@example.com',
        ]);

        $this->assertInstanceOf(EventsTestUser::class, $user);
        $this->assertTrue($user->exists);
        $this->assertSame('John Doe', $user->name);
        $this->assertSame('john@example.com', $user->email);

        $retrieved = EventsTestUser::find($user->id);
        $this->assertNotNull($retrieved);
        $this->assertSame('John Doe', $retrieved->name);
    }

    public function testCreatingEventIsFired(): void
    {
        EventsTestUser::creating(function (EventsTestUser $user) {
            EventsTestUser::$eventLog[] = 'creating:' . $user->name;
        });

        $user = EventsTestUser::create([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
        ]);

        $this->assertContains('creating:Jane Doe', EventsTestUser::$eventLog);
    }

    public function testCreatedEventIsFired(): void
    {
        EventsTestUser::created(function (EventsTestUser $user) {
            EventsTestUser::$eventLog[] = 'created:' . $user->id;
        });

        $user = EventsTestUser::create([
            'name' => 'Bob Smith',
            'email' => 'bob@example.com',
        ]);

        $this->assertContains('created:' . $user->id, EventsTestUser::$eventLog);
    }

    public function testUpdatingAndUpdatedEventsAreFired(): void
    {
        EventsTestUser::updating(function (EventsTestUser $user) {
            EventsTestUser::$eventLog[] = 'updating:' . $user->name;
        });

        EventsTestUser::updated(function (EventsTestUser $user) {
            EventsTestUser::$eventLog[] = 'updated:' . $user->name;
        });

        $user = EventsTestUser::create([
            'name' => 'Original Name',
            'email' => 'original@example.com',
        ]);

        EventsTestUser::$eventLog = [];

        $user->name = 'Updated Name';
        $user->save();

        $this->assertContains('updating:Updated Name', EventsTestUser::$eventLog);
        $this->assertContains('updated:Updated Name', EventsTestUser::$eventLog);
    }

    public function testSavingAndSavedEventsAreFired(): void
    {
        EventsTestUser::saving(function (EventsTestUser $user) {
            EventsTestUser::$eventLog[] = 'saving:' . $user->name;
        });

        EventsTestUser::saved(function (EventsTestUser $user) {
            EventsTestUser::$eventLog[] = 'saved:' . $user->name;
        });

        $user = EventsTestUser::create([
            'name' => 'Save Test',
            'email' => 'save@example.com',
        ]);

        $this->assertContains('saving:Save Test', EventsTestUser::$eventLog);
        $this->assertContains('saved:Save Test', EventsTestUser::$eventLog);
    }

    public function testDeletingAndDeletedEventsAreFired(): void
    {
        EventsTestUser::deleting(function (EventsTestUser $user) {
            EventsTestUser::$eventLog[] = 'deleting:' . $user->id;
        });

        EventsTestUser::deleted(function (EventsTestUser $user) {
            EventsTestUser::$eventLog[] = 'deleted:' . $user->id;
        });

        $user = EventsTestUser::create([
            'name' => 'Delete Test',
            'email' => 'delete@example.com',
        ]);

        $userId = $user->id;
        EventsTestUser::$eventLog = [];

        $user->delete();

        $this->assertContains('deleting:' . $userId, EventsTestUser::$eventLog);
        $this->assertContains('deleted:' . $userId, EventsTestUser::$eventLog);
    }

    public function testCreatingListenerStopsCreationByThrowing(): void
    {
        $exception = new RuntimeException('Blocked users are not stored.');

        EventsTestUser::creating(function (EventsTestUser $user) use ($exception): void {
            if ($user->name === 'Blocked') {
                throw $exception;
            }
        });

        $user = new EventsTestUser([
            'name' => 'Blocked',
            'email' => 'blocked@example.com',
        ]);

        try {
            $user->save();
            $this->fail('The listener exception was not thrown.');
        } catch (RuntimeException $caught) {
            $this->assertSame($exception, $caught);
        }

        $this->assertFalse($user->exists);
        $this->assertNull(EventsTestUser::where('email', 'blocked@example.com')->first());
    }

    #[DataProvider('beforeEventWrites')]
    public function testBeforeEventListenerThatReturnsAValueThrows(string $event, mixed $response, Closure $write): void
    {
        $user = EventsTestTrashableUser::create(['name' => 'Stored', 'email' => 'stored@example.com']);

        EventsTestTrashableUser::{$event}(fn (): mixed => $response);

        try {
            $write($user);
            $this->fail('The listener response was not rejected.');
        } catch (LogicException $exception) {
            $this->assertSame(
                "A [{$event}] listener of [" . EventsTestTrashableUser::class . '] returned a value. '
                . 'A model event listener returns nothing: throw an exception to stop a write.',
                $exception->getMessage(),
            );
        }

        $this->assertDatabaseCount('tmp_users', 1);
        $this->assertDatabaseHas('tmp_users', ['name' => 'Stored', 'email' => 'stored@example.com', 'deleted_at' => null]);
    }

    /**
     * @return array<string, array{string, mixed, Closure(EventsTestTrashableUser): void}>
     */
    public static function beforeEventWrites(): array
    {
        $create = fn () => EventsTestTrashableUser::create(['name' => 'New', 'email' => 'new@example.com']);

        return [
            'saving' => ['saving', false, fn (EventsTestTrashableUser $user) => $user->update(['name' => 'Changed'])],
            'creating' => ['creating', false, $create],
            'updating' => ['updating', false, fn (EventsTestTrashableUser $user) => $user->update(['name' => 'Changed'])],
            'deleting' => ['deleting', false, fn (EventsTestTrashableUser $user) => $user->delete()],
            'restoring' => ['restoring', false, fn (EventsTestTrashableUser $user) => $user->restore()],
            'forceDeleting' => ['forceDeleting', false, fn (EventsTestTrashableUser $user) => $user->forceDelete()],
            // A value other than false used to skip the listeners after it without a word.
            'a value other than false' => ['creating', true, $create],
        ];
    }

    public function testAfterEventListenerMayReturnAValue(): void
    {
        EventsTestUser::created(fn (): bool => false);
        EventsTestUser::saved(fn (): string => 'saved');

        $user = EventsTestUser::create(['name' => 'Stored', 'email' => 'stored@example.com']);

        $this->assertTrue($user->exists);
        $this->assertDatabaseHas('tmp_users', ['email' => 'stored@example.com']);
    }

    public function testObserverMethodsAreCalled(): void
    {
        EventsTestUser::observe(EventsTestUserObserver::class);

        $user = EventsTestUser::create([
            'name' => 'Observer Test',
            'email' => 'observer@example.com',
        ]);

        $this->assertContains('observer:creating:Observer Test', EventsTestUser::$eventLog);
        $this->assertContains('observer:created:' . $user->id, EventsTestUser::$eventLog);
    }
}

class EventsTestUser extends Model
{
    protected ?string $table = 'tmp_users';

    protected array $fillable = ['name', 'email'];

    public static array $eventLog = [];
}

class EventsTestTrashableUser extends Model
{
    use SoftDeletes;

    protected ?string $table = 'tmp_users';

    protected array $fillable = ['name', 'email'];
}

class EventsTestUserObserver
{
    public function creating(EventsTestUser $user): void
    {
        EventsTestUser::$eventLog[] = 'observer:creating:' . $user->name;
    }

    public function created(EventsTestUser $user): void
    {
        EventsTestUser::$eventLog[] = 'observer:created:' . $user->id;
    }
}
