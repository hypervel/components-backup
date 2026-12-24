<?php

declare(strict_types=1);

namespace ExtraArguments;

use App\Post;
use App\User;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Collection;
use Hypervel\Database\Query\Builder as QueryBuilder;

/**
 * @param Builder<Post> $posts
 * @param Collection<int, Post> $loaded
 */
function testArgumentsTheMethodCannotRead(Builder $posts, Collection $loaded, Post $post, User $user, QueryBuilder $query): void
{
    $posts->with('user', 'comments');
    $posts->with('user', fn ($relation) => $relation);
    $posts->withCount('comments', 'tags');
    Post::with('user', 'comments');
    $post->load('user', 'comments');
    $post->only('title', 'body');
    $post->isDirty('title', 'body');
    $loaded->loadMissing('user', 'comments');
    User::factory()->recycle($user, $user);
    $query->orWhere('title', '=', 'First', 'extra');
}

/**
 * @param Builder<Post> $posts
 * @param list<string> $relations
 */
function testEverythingElse(Builder $posts, Post $post, QueryBuilder $query, array $relations): void
{
    $posts->with(['user', 'comments']);
    $posts->with(...$relations);
    $post->only(['title', 'body']);
    $posts->where('title', '=', 'First');
    $posts->where('title', 'First');

    // These read their extra arguments.
    $query->select('title', 'body');
    $query->groupBy('title', 'body');
}

function testOwnMethods(CountsArguments $counter): void
{
    $counter->wasGiven('first', 'second');
    $counter->all('first', 'second');
}

class CountsArguments
{
    public function wasGiven(?string $name = null): bool
    {
        // A comment naming func_get_args() is not a call to it: this method only counts.
        return func_num_args() > 0;
    }

    /**
     * @return list<mixed>
     */
    public function all(string $first): array
    {
        return \func_get_args();
    }
}

/**
 * @param Builder<Post> $posts
 */
function testForwardedMethods(User $user, Builder $posts): void
{
    $user->posts()->with('user', 'comments');
    $user->posts()->withCount('comments', 'tags');
    Post::withCount('comments', 'tags');
    $posts->orWhere('title', '=', 'First', 'extra');

    // Forwarded to a method that reads its extra arguments.
    $user->posts()->select('title', 'body');
}
