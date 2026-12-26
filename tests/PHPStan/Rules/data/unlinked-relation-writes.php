<?php

declare(strict_types=1);

namespace UnlinkedRelationWrites;

use App\Post;
use App\User;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Database\Eloquent\Relations\BelongsToMany;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Database\Eloquent\Relations\HasManyThrough;
use Hypervel\Database\Eloquent\Relations\MorphMany;
use Hypervel\Database\Eloquent\Relations\Relation;

/**
 * @param BelongsTo<User, Post> $author
 * @param BelongsToMany<Post, User> $tagged
 * @param HasManyThrough<Post, User, User> $through
 * @param HasMany<Post, User> $posts
 */
function testWritesTheRelationCannotLink(BelongsTo $author, BelongsToMany $tagged, HasManyThrough $through, HasMany $posts): void
{
    $author->create(['name' => 'Taylor']);
    $author->make();
    $author->firstOrCreate(['name' => 'Taylor']);
    $author->TRUNCATE();
    $tagged->firstOrNew(['title' => 'First']);
    $tagged->make();
    $tagged->upsert([], 'id');
    $through->firstOrCreate(['title' => 'First']);
    $through->updateOrCreate(['title' => 'First']);
    $through->forceCreateOrRestore(['title' => 'First']);
    $posts->insert(['title' => 'First']);
    $posts->insertGetId(['title' => 'First']);
    $posts->fillAndInsert([['title' => 'First']]);
    $posts->newModelInstance();
    $posts->truncate();
}

/**
 * @param BelongsToMany<Post, User> $tagged
 * @param HasMany<Post, User> $posts
 * @param MorphMany<Post, User> $morphed
 * @param Builder<Post> $query
 */
function testWritesTheRelationLinks(BelongsToMany $tagged, HasMany $posts, MorphMany $morphed, Builder $query): void
{
    $posts->create(['title' => 'First']);
    $posts->make();
    $posts->firstOrNew(['title' => 'First']);
    $posts->forceCreate(['title' => 'First']);
    $posts->upsert([], 'id');
    $posts->forceRestoreOrCreate(['title' => 'First']);
    $morphed->forceCreate(['title' => 'First']);
    $tagged->create(['title' => 'First']);
    $tagged->firstOrCreate(['title' => 'First']);
    $tagged->forceRestoreOrCreate(['title' => 'First']);

    // The relation's own where selects the rows these act on.
    $posts->update(['title' => 'Second']);
    $posts->delete();

    // A builder is the way to write a row without the link.
    $query->insert(['title' => 'First']);
    $query->create(['title' => 'First']);
}

/**
 * @param HasMany<Post, User>|BelongsTo<User, Post> $either
 * @param BelongsTo<User, Post>|BelongsTo<Post, User> $sameClass
 * @param Relation<Post, User, mixed> $relation
 */
function testUnionsAndTheBaseClass(BelongsTo|HasMany $either, BelongsTo $sameClass, Relation $relation): void
{
    // Each member is judged by itself, so the one that cannot link the row is reported.
    $either->create([]);

    // Two members of one relation class are reported once.
    $sameClass->create([]);

    // Some relation defines create(), and none defines insert().
    $relation->create([]);
    $relation->insert([]);
}
