<?php

declare(strict_types=1);

namespace SoftDeleteMethods;

use App\Group;
use App\Post;
use App\User;
use DateTimeInterface;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Factories\Factory;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Database\Eloquent\Relations\MorphTo;

/**
 * @param Builder<Post> $posts
 * @param HasMany<Post, User> $relation
 */
function testModelsWithoutSoftDeletes(Builder $posts, HasMany $relation, Post $post): void
{
    $posts->withTrashed();
    $posts->withoutTrashed();
    $posts->onlyTrashed();
    $posts->restore();
    $posts->restoreOrCreate(['title' => 'First']);
    $posts->createOrRestore(['title' => 'First']);
    $posts->forceCreateOrRestore(['title' => 'First']);
    $posts->forceRestoreOrCreate(['title' => 'First']);
    Post::query()->withTrashed();
    Post::onlyTrashed();
    $post->restore();
    $relation->onlyTrashed();
    $relation->restoreOrCreate(['title' => 'First']);
    Post::factory()->trashed();
}

/**
 * @param Builder<User> $users
 * @param Builder<Model> $models
 * @param Builder<Archive> $archives
 * @param MorphTo<Model, Post> $morph
 */
function testEverythingElse(Builder $users, Builder $models, Builder $archives, MorphTo $morph, User $user, Version $version): void
{
    $users->withTrashed();
    User::query()->onlyTrashed();
    $user->restore();
    User::factory()->trashed();
    Group::query()->withTrashed();
    Subgroup::query()->withTrashed();

    // The model queried may be a subclass that soft deletes.
    $models->withTrashed();
    $archives->onlyTrashed();

    // A polymorphic relation decides for each model it loads.
    $morph->withTrashed();

    // These classes define the method themselves.
    $version->restore();
    VersionFactory::new()->trashed();
}

abstract class Archive extends Model
{
}

class Subgroup extends Group
{
}

trait Purges
{
    public function purge(): void
    {
        // The trait is written for any model, so it checks before it calls.
        if (static::isSoftDeletable()) {
            static::query()->onlyTrashed()->forceDelete();
        }
    }
}

final class Receipt extends Model
{
    use Purges;

    public function restoreAll(): void
    {
        static::query()->restore();
    }
}

class Version extends Model
{
    public function restore(): void
    {
    }
}

/** @extends Factory<Version> */
class VersionFactory extends Factory
{
    protected ?string $model = Version::class;

    public function definition(): array
    {
        return [];
    }

    public function trashed(?DateTimeInterface $deletedAt = null): static
    {
        return $this->state(['archived_at' => $deletedAt]);
    }
}

/**
 * @param Builder<Post>|Post $either
 * @param Builder<Post>|HasMany<User, Group> $mixed
 */
function testUnions(Builder|Post $either, Builder|HasMany $mixed): void
{
    // Every receiver queries a model without soft deletes, which is named once.
    $either->restore();

    // One receiver queries a model that soft deletes.
    $mixed->withTrashed();
}
