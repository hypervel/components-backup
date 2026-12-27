<?php

declare(strict_types=1);

namespace Hypervel\Tests\Database\Eloquent\QueryCountTest;

use Carbon\CarbonImmutable;
use Closure;
use Hypervel\Database\Eloquent\Attributes\Touches;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\DeletedAt;
use Hypervel\Database\Eloquent\Columns\Fillable;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Database\Eloquent\Relations\BelongsToMany;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Database\Eloquent\SoftDeletes;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Database\SQLiteConnection;
use Hypervel\Tests\Database\Concerns\InteractsWithInMemoryConnection;
use Hypervel\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_column;
use function implode;

/**
 * The number of queries each common operation runs.
 *
 * A change that makes one of them run another query fails here and names the operation, since no
 * other test counts queries across the model's whole surface. Raise a number only for a query the
 * operation cannot do without.
 */
class QueryCountTest extends TestCase
{
    use InteractsWithInMemoryConnection;

    private SQLiteConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->useInMemoryConnection();
        $schema = $this->connection->getSchemaBuilder();

        $schema->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->integer('votes')->default(0);
            $table->timestamps();
        });

        $schema->create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        $schema->create('role_user', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['user_id', 'role_id']);
        });

        $schema->create('posts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('title')->unique();
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('comments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('post_id');
            $table->string('body');
            $table->timestamps();
        });
    }

    /**
     * @param Closure(User, Post, Comment, Role): mixed $operation
     */
    #[DataProvider('operations')]
    public function testAnOperationRunsOnlyTheQueriesItNeeds(Closure $operation, int $queries): void
    {
        $user = User::query()->create(['name' => 'Ann', 'email' => 'ann@example.com']);
        $role = Role::query()->create(['name' => 'admin']);
        $user->roles()->attach($role->id);
        $post = $user->posts()->create(['title' => 'First']);
        $comment = $post->comments()->create(['body' => 'Hello']);
        $user->posts()->create(['title' => 'Trashed'])->delete();

        $this->connection->enableQueryLog();

        $operation($user, $post, $comment, $role);

        $log = array_column($this->connection->getQueryLog(), 'query');

        $this->assertCount($queries, $log, implode("\n", $log));
    }

    /**
     * @return iterable<string, array{Closure(User, Post, Comment, Role): mixed, int}>
     */
    public static function operations(): iterable
    {
        yield 'create' => [static fn () => User::query()->create(['name' => 'Bob', 'email' => 'bob@example.com']), 1];
        yield 'find' => [static fn (User $user) => User::query()->find($user->id), 1];
        yield 'save a change' => [static fn (User $user) => $user->fill(['name' => 'Anna'])->save(), 1];
        yield 'save without a change' => [static fn (User $user) => $user->save(), 0];
        yield 'increment' => [static fn (User $user) => $user->increment('votes'), 1];
        yield 'refresh' => [static fn (User $user) => $user->refresh(), 1];
        yield 'delete' => [static fn (User $user, Post $post, Comment $comment, Role $role) => $role->delete(), 1];
        yield 'soft delete' => [static fn (User $user, Post $post) => $post->delete(), 1];
        yield 'soft delete, then restore' => [static function (User $user, Post $post): void {
            $post->delete();
            $post->restore();
        }, 2];
        yield 'force delete' => [static fn (User $user, Post $post) => $post->forceDelete(), 1];

        yield 'create through a relation' => [static fn (User $user) => $user->posts()->create(['title' => 'Second']), 1];
        yield 'create two through a relation' => [static fn (User $user) => $user->posts()->createMany([['title' => 'Second'], ['title' => 'Third']]), 2];
        yield 'find or create, found' => [static fn () => User::query()->firstOrCreate(['email' => 'ann@example.com'], ['name' => 'Ann']), 1];
        yield 'find or create, created' => [static fn () => User::query()->firstOrCreate(['email' => 'bob@example.com'], ['name' => 'Bob']), 2];
        yield 'update or create, updated' => [static fn () => User::query()->updateOrCreate(['email' => 'ann@example.com'], ['name' => 'Anna']), 2];
        yield 'update or create, created' => [static fn () => User::query()->updateOrCreate(['email' => 'bob@example.com'], ['name' => 'Bob']), 2];
        yield 'create or find, created' => [static fn () => User::query()->createOrFirst(['email' => 'bob@example.com'], ['name' => 'Bob']), 1];
        yield 'restore or create, restored' => [static fn () => Post::query()->restoreOrCreate(['title' => 'Trashed']), 2];
        yield 'find or create through a relation, found' => [static fn (User $user) => $user->posts()->firstOrCreate(['title' => 'First']), 1];

        // A comment touches its post. Nothing listens to the post, so it is updated and never read.
        yield 'save a model that touches its owner' => [static fn (User $user, Post $post, Comment $comment) => $comment->fill(['body' => 'Hi'])->save(), 2];
        yield 'create a model that touches its owner' => [static fn (User $user, Post $post) => $post->comments()->create(['body' => 'More']), 2];
        yield 'delete a model that touches its owner' => [static fn (User $user, Post $post, Comment $comment) => $comment->delete(), 2];

        yield 'attach' => [static fn (User $user) => $user->roles()->attach(2), 1];
        yield 'detach' => [static fn (User $user, Post $post, Comment $comment, Role $role) => $user->roles()->detach([$role->id]), 1];
        yield 'sync without a change' => [static fn (User $user, Post $post, Comment $comment, Role $role) => $user->roles()->sync([$role->id]), 1];
        yield 'sync with a change' => [static fn (User $user) => $user->roles()->sync([]), 2];
        yield 'create through a many-to-many relation' => [static fn (User $user) => $user->roles()->create(['name' => 'editor']), 2];
        yield 'force create two through a many-to-many relation' => [static fn (User $user) => $user->roles()->forceCreateMany([['name' => 'editor'], ['name' => 'author']]), 4];
        yield 'find or create through a many-to-many relation, created' => [static fn (User $user) => $user->roles()->firstOrCreate(['name' => 'editor']), 4];

        yield 'eager load one relation' => [static fn () => User::query()->with('posts')->get(), 2];
        yield 'eager load a nested relation' => [static fn () => User::query()->with('posts.comments')->get(), 3];
        yield 'count a relation' => [static fn () => User::query()->withCount('posts')->get(), 1];
        yield 'count a relation of a loaded model' => [static fn (User $user) => $user->loadCount('posts'), 1];
        yield 'filter by a relation' => [static fn () => User::query()->whereHas('posts')->get(), 1];
        yield 'load a relation, then ask for it again' => [static fn (User $user) => $user->load('posts')->loadMissing('posts'), 1];
        yield 'pluck' => [static fn () => User::query()->pluck('name', 'id'), 1];
        yield 'paginate' => [static fn () => User::query()->paginate(15), 2];
    }
}

class UserColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    #[Fillable]
    public string $name;

    #[Fillable]
    public string $email;

    public int $votes = 0;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}

#[UseColumns(UserColumns::class)]
class User extends Model
{
    protected ?string $table = 'users';

    /**
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'user_id');
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user', 'user_id', 'role_id');
    }
}

class RoleColumns extends Columns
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

#[UseColumns(RoleColumns::class)]
class Role extends Model
{
    protected ?string $table = 'roles';
}

class PostColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    public int $user_id;

    #[Fillable]
    public string $title;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;

    #[DeletedAt]
    public ?CarbonImmutable $deleted_at;
}

#[UseColumns(PostColumns::class)]
class Post extends Model
{
    use SoftDeletes;

    protected ?string $table = 'posts';

    /**
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'post_id');
    }
}

class CommentColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    public int $post_id;

    #[Fillable]
    public string $body;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}

#[UseColumns(CommentColumns::class)]
class Comment extends Model
{
    protected ?string $table = 'comments';

    /**
     * @return BelongsTo<Post, $this>
     */
    #[Touches]
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'post_id');
    }
}
