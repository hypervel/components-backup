<?php

namespace RelationshipQueryCallbackCompatibility;

use App\Comment;
use App\Group;
use App\Post;
use App\PostBuilder;
use App\PostComment;
use App\Role;
use App\User;
use Closure;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\Relation;
use Hypervel\Database\Query\Expression;

function ordinaryCallbacks(User $user): void
{
    User::query()->whereHas('accounts', callback: function (Builder $query) {
        $query->whereKey(1);
    });

    User::whereDoesntHave('posts', callback: function (PostBuilder $query) {
        $query->whereKey(1);
    });

    User::query()->whereHas($user->posts(), function (PostBuilder $query) {
        $query->whereKey(1);
    });

    User::query()->orWhereHas('posts.comments', function (Builder $query) {
        $query->whereKey(1);
    });

    User::query()->whereDoesntHave('accounts');
    User::orWhereDoesntHave('accounts', null);
    User::query()->whereHas('accounts', count: new Expression('1'));
}

function morphCallbacks(Comment $comment): void
{
    Comment::query()->whereHasMorph('commentable', [Post::class], function (PostBuilder $query, string $type) {
        $query->whereKey(1);
    });

    Comment::whereHasMorph($comment->commentable(), '*', function (Builder $query) {
        $query->whereKey(1);
    });

    Comment::query()->whereHasMorph('commentable', [], function (Builder $query) {
        $query->whereKey(1);
    });
}

function declaredMorphCallbacks(PostComment $comment, string $unknown): void
{
    PostComment::query()->whereHasMorph('commentable', '*', function (PostBuilder $query) {
        $query->whereKey(1);
    });

    PostComment::whereHasMorph('commentable', $unknown, function (PostBuilder $query) {
        $query->whereKey(1);
    });

    PostComment::whereHasMorph($comment->commentable(), Post::class, function (PostBuilder $query) {
        $query->whereKey(1);
    });
}

function invalidMorphCallbacks(): void
{
    Comment::whereHasMorph('commentable', Post::class, function (int $query) {});
    Comment::whereHasMorph('commentable', Post::class, function (Builder $query, int $type) {});
    Comment::whereHasMorph('commentable', User::class, function (PostBuilder $query) {});
}

function eagerCallbacks(): void
{
    User::withWhereHas('accounts', function (Builder|Relation $query) {
        $query->where('active', true);
    });

    User::query()->withWhereHas('posts.comments', function (Builder|Relation $query) {
        $query->whereKey(1);
    });

    User::withWhereHas(relation: 'posts', callback: function ($query) {
        $query->whereKey(1);
    }, count: new Expression('1'));

    User::withWhereHas('accounts');
    User::query()->withWhereHas('accounts', null);

    User::withWhereHas('accounts', function (Builder $query) {});
    User::query()->withWhereHas('accounts', function (Relation $query) {});

    User::withWhereHas('posts', fn (PostBuilder|Relation $query) => $query->whereKey(1));
    User::withWhereHas('posts:id');
    User::withWhereHas('accounts', function (Builder|\Hypervel\Database\Eloquent\Relations\HasMany $query) {});
    // REMOVED: with('accounts', fn (Relation $query) => ...) - the name and callback pair is not supported.
    // REMOVED: with('accounts', 'posts') - several names go in one array.
    // REMOVED: the whereRelation(), whereMorphRelation() and withWhereRelation() cases, with their siblings -
    // those methods are not supported. A closure passed to whereHas() or whereHasMorph() is checked above and below.
}

/**
 * @param Closure(Builder<User>): void $userCallback
 * @param Closure(PostBuilder<Post>): void $postCallback
 * @param Closure(Builder<Role>): void $roleCallback
 * @param Closure(Builder<Group>): void $groupCallback
 */
function typedMorphCallbacks(Closure $userCallback, Closure $postCallback, Closure $roleCallback, Closure $groupCallback): void
{
    Comment::whereHasMorph('commentable', Post::class, $userCallback);
    Comment::whereHasMorph('commentable', Post::class, $postCallback);
    Comment::whereHasMorph('commentable', 'post', $postCallback);
    Comment::whereHasMorph('commentable', ['post'], $postCallback);
    Comment::whereHasMorph('commentable', Group::class, $roleCallback);
    Comment::whereHasMorph('commentable', '\App\Group', $groupCallback);

    Comment::whereHasMorph('commentable', 'post', $userCallback);
    Comment::whereHasMorph('commentable', Group::class, $groupCallback);
}

/**
 * @template TPost of Post
 * @template TModel of Model
 *
 * @param class-string<TPost> $postType
 * @param Closure(PostBuilder<TPost>): void $postCallback
 * @param class-string<TModel> $modelType
 * @param Closure(Builder<TModel>): void $modelCallback
 */
function genericMorphCallbacks(string $postType, Closure $postCallback, string $modelType, Closure $modelCallback): void
{
    Comment::whereHasMorph('commentable', $postType, $postCallback);
    Comment::whereHasMorph('commentable', $postType, static fn ($query) => $postCallback($query));

    Comment::whereHasMorph('commentable', $modelType, $modelCallback);
}

/**
 * @template TModel of Model
 *
 * @param Relation<TModel, *, *> $relation
 * @param Closure(Builder<TModel>): void $callback
 * @param Relation<*, *, *> $unknown
 * @param Relation<Post, *, *>|Relation<User, *, *> $either
 */
function forwardRelationships(Relation $relation, Closure $callback, Relation $unknown, Relation $either): void
{
    User::query()->whereHas($relation, $callback);
    User::query()->whereHas($unknown);
    User::query()->whereHas($either);
}
