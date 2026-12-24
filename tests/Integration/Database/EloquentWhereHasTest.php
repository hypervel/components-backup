<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Database\EloquentWhereHasTest;

use Closure;
use Hypervel\Database\Eloquent\Builder as EloquentBuilder;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Database\Eloquent\Relations\MorphMany;
use Hypervel\Database\Query\Builder as QueryBuilder;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Support\Facades\DB;
use Hypervel\Support\Facades\Schema;
use Hypervel\Tests\Database\Fixtures\Models\Comment;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class EloquentWhereHasTest extends DatabaseTestCase
{
    /**
     * Set up the database after refreshing it.
     */
    protected function afterRefreshingDatabase(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->increments('id');
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id');
            $table->boolean('public');
        });

        Schema::create('texts', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('post_id');
            $table->text('content');
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->increments('id');
            $table->string('commentable_type');
            $table->integer('commentable_id');
        });

        $user = User::create();
        $post = tap((new Post(['public' => true]))->user()->associate($user))->save();
        (new Comment)->commentable()->associate($post)->save();
        (new Text(['content' => 'test']))->post()->associate($post)->save();

        $user = User::create();
        $post = tap((new Post(['public' => false]))->user()->associate($user))->save();
        (new Comment)->commentable()->associate($post)->save();
        (new Text(['content' => 'test2']))->post()->associate($post)->save();
    }

    // REMOVED: the whereRelation() halves of the four callback tests below, and testWhereRelation,
    // testOrWhereRelation, testWhereDoesntHaveRelation, testOrWhereDoesntHaveRelation and their nested and
    // morph forms - whereRelation() and its siblings are not supported in Hypervel. The tests that follow
    // pass the same condition to whereHas() and whereDoesntHave() as a closure.

    #[DataProvider('dataProviderWhereHasCallback')]
    public function testWhereHasCallback(Closure $callbackEloquent, Closure $callbackQuery): void
    {
        $userWhereHas = User::whereHas('posts', $callbackEloquent);
        $query = DB::table('users')->whereExists($callbackQuery);

        $this->assertEquals($userWhereHas->getQuery()->toSql(), $query->toSql());
        $this->assertEquals($userWhereHas->first()->id, $query->first()->id);
    }

    #[DataProvider('dataProviderWhereHasCallback')]
    public function testOrWhereHasCallback(Closure $callbackEloquent, Closure $callbackQuery): void
    {
        $userOrWhereHas = User::orWhereHas('posts', $callbackEloquent);
        $query = DB::table('users')->orWhereExists($callbackQuery);

        $this->assertEquals($userOrWhereHas->getQuery()->toSql(), $query->toSql());
        $this->assertEquals($userOrWhereHas->first()->id, $query->first()->id);
    }

    #[DataProvider('dataProviderWhereHasCallback')]
    public function testWhereDoesntHaveCallback(Closure $callbackEloquent, Closure $callbackQuery): void
    {
        $userWhereDoesntHave = User::whereDoesntHave('posts', $callbackEloquent);
        $query = DB::table('users')->whereNotExists($callbackQuery);

        $this->assertEquals($userWhereDoesntHave->getQuery()->toSql(), $query->toSql());
        $this->assertEquals($userWhereDoesntHave->first()->id, $query->first()->id);
    }

    #[DataProvider('dataProviderWhereHasCallback')]
    public function testOrWhereDoesntHaveCallback(Closure $callbackEloquent, Closure $callbackQuery): void
    {
        $userOrWhereDoesntHave = User::orWhereDoesntHave('posts', $callbackEloquent);
        $query = DB::table('users')->orWhereNotExists($callbackQuery);

        $this->assertEquals($userOrWhereDoesntHave->getQuery()->toSql(), $query->toSql());
        $this->assertEquals($userOrWhereDoesntHave->first()->id, $query->first()->id);
    }

    /**
     * Provide equivalent Eloquent and query builder callbacks.
     */
    public static function dataProviderWhereHasCallback(): array
    {
        $callbackArray = function ($value) {
            $callbackEloquent = function (EloquentBuilder $builder) use ($value) {
                $builder->selectRaw('id')->where('public', $value);
            };

            // Mirror the separate predicate groups Eloquent creates for the relation and its scope.
            $callbackQuery = function (QueryBuilder $builder) use ($value) {
                $hasMany = app()->make(User::class)->posts();

                $builder->from('posts')->addSelect(['*'])->where(
                    fn (QueryBuilder $query) => $query->whereColumn(
                        $hasMany->getQualifiedParentKeyName(),
                        '=',
                        $hasMany->getQualifiedForeignKeyName(),
                    ),
                );

                $builder->selectRaw('id')->where(
                    fn (QueryBuilder $query) => $query->where('public', $value),
                );
            };

            return [
                $callbackEloquent,
                $callbackQuery,
            ];
        };

        return [
            'Find user with post.public = true' => $callbackArray(true),
            'Find user with post.public = false' => $callbackArray(false),
        ];
    }

    public function testWhereHas(): void
    {
        $users = User::whereHas('posts', fn (EloquentBuilder $query) => $query->where('public', true))->get();

        $this->assertEquals([1], $users->pluck('id')->all());
    }

    public function testOrWhereHas(): void
    {
        $users = User::whereHas('posts', fn (EloquentBuilder $query) => $query->where('public', true))
            ->orWhereHas('posts', fn (EloquentBuilder $query) => $query->where('public', false))
            ->get();

        $this->assertEquals([1, 2], $users->pluck('id')->all());
    }

    public function testNestedWhereHas(): void
    {
        $users = User::whereHas('posts.texts', fn (EloquentBuilder $query) => $query->where('content', 'test'))->get();

        $this->assertEquals([1], $users->pluck('id')->all());
    }

    public function testNestedOrWhereHas(): void
    {
        $users = User::whereHas('posts.texts', fn (EloquentBuilder $query) => $query->where('content', 'test'))
            ->orWhereHas('posts.texts', fn (EloquentBuilder $query) => $query->where('content', 'test2'))
            ->get();

        $this->assertEquals([1, 2], $users->pluck('id')->all());
    }

    public function testWhereDoesntHave(): void
    {
        $users = User::whereDoesntHave('posts', fn (EloquentBuilder $query) => $query->where('public', true))->get();

        $this->assertEquals([2], $users->pluck('id')->all());
    }

    public function testOrWhereDoesntHave(): void
    {
        $users = User::whereDoesntHave('posts', fn (EloquentBuilder $query) => $query->where('public', true))
            ->orWhereDoesntHave('posts', fn (EloquentBuilder $query) => $query->where('public', false))
            ->get();

        $this->assertEquals([1, 2], $users->pluck('id')->all());
    }

    public function testNestedWhereDoesntHave(): void
    {
        $users = User::whereDoesntHave('posts.texts', fn (EloquentBuilder $query) => $query->where('content', 'test'))->get();

        $this->assertEquals([2], $users->pluck('id')->all());
    }

    public function testNestedOrWhereDoesntHave(): void
    {
        $users = User::whereDoesntHave('posts.texts', fn (EloquentBuilder $query) => $query->where('content', 'test'))
            ->orWhereDoesntHave('posts.texts', fn (EloquentBuilder $query) => $query->where('content', 'test2'))
            ->get();

        $this->assertEquals([1, 2], $users->pluck('id')->all());
    }

    public function testWithCount(): void
    {
        $users = User::whereHas('posts', function ($query) {
            $query->where('public', true);
        })->get();

        $this->assertEquals([1], $users->pluck('id')->all());
    }
}

class Post extends Model
{
    public bool $timestamps = false;

    protected array $guarded = [];

    protected array $withCount = ['comments'];

    /**
     * Get the comments for the post.
     */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    /**
     * Get the texts for the post.
     */
    public function texts(): HasMany
    {
        return $this->hasMany(Text::class);
    }

    /**
     * Get the user that owns the post.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

class Text extends Model
{
    public bool $timestamps = false;

    protected array $guarded = [];

    /**
     * Get the post that owns the text.
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}

class User extends Model
{
    public bool $timestamps = false;

    /**
     * Get the posts for the user.
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }
}
