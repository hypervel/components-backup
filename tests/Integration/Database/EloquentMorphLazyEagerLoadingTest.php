<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Database\EloquentMorphLazyEagerLoadingTest;

use Hypervel\Database\Eloquent\Attributes\CollectedBy;
use Hypervel\Database\Eloquent\Collection;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Database\Eloquent\Relations\Relation;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Support\Facades\Schema;
use Hypervel\Tests\Database\Fixtures\Models\Comment;
use Hypervel\Tests\Database\Fixtures\Models\MorphEagerLoading\User;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;

class EloquentMorphLazyEagerLoadingTest extends DatabaseTestCase
{
    /**
     * Create the test tables and related models.
     */
    protected function afterRefreshingDatabase(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->increments('id');
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->increments('post_id');
            $table->unsignedInteger('user_id');
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->increments('id');
            $table->string('commentable_type');
            $table->integer('commentable_id');
        });

        $user = User::create();

        $post = tap((new Post)->user()->associate($user))->save();

        (new Comment)->commentable()->associate($post)->save();
    }

    public function testLazyEagerLoading(): void
    {
        $comment = Comment::first();

        $comment->loadMorph('commentable', [
            Post::class => ['user'],
        ]);

        $this->assertTrue($comment->relationLoaded('commentable'));
        $this->assertTrue($comment->commentable->relationLoaded('user'));
    }

    public function testLazyEagerLoadingWithMorphMap(): void
    {
        Relation::morphMap(['post' => Post::class]);

        $comment = Comment::first();
        $comment->loadMorph('commentable', ['post' => ['user']]);

        $this->assertTrue($comment->commentable->relationLoaded('user'));

        $comments = Comment::all();
        $comments->loadMorph('commentable', ['post' => ['user']]);

        $this->assertTrue($comments[0]->commentable->relationLoaded('user'));
    }

    public function testRelatedModelsAreLoadedThroughTheirOwnCollection(): void
    {
        PostCollection::$calls = [];

        $comments = Comment::query()->get();
        $comments->loadMorph('commentable', [Post::class => ['user']]);
        $comments->loadMorphCount('commentable', [Post::class => ['user']]);

        $this->assertSame([['load', ['user']], ['loadCount', ['user']]], PostCollection::$calls);
    }
}

#[CollectedBy(PostCollection::class)]
class Post extends Model
{
    public bool $timestamps = false;

    protected ?string $primaryKey = 'post_id';

    /**
     * Get the post's user.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

/**
 * @extends Collection<int, Post>
 */
class PostCollection extends Collection
{
    /** @var list<array{string, array<array-key, mixed>|string}> */
    public static array $calls = [];

    /**
     * Record the relations each call loads.
     */
    public function load(array|string $relations): static
    {
        static::$calls[] = [__FUNCTION__, $relations];

        return parent::load($relations);
    }

    /**
     * Record the relations each call counts.
     */
    public function loadCount(array|string $relations): static
    {
        static::$calls[] = [__FUNCTION__, $relations];

        return parent::loadCount($relations);
    }
}
