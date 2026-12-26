<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Database\EloquentRelationRestoreOrCreateTest;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\DeletedAt;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsToMany;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Database\Eloquent\SoftDeletes;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Support\Facades\Schema;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestWith;

class EloquentRelationRestoreOrCreateTest extends DatabaseTestCase
{
    /**
     * Create the related models and their intermediate table.
     */
    protected function afterRefreshingDatabase(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->increments('id');
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id')->nullable();
            $table->string('title');
            $table->softDeletes();
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id')->nullable();
            $table->string('body')->unique();
            $table->softDeletes();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->softDeletes();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('role_id');
        });
    }

    public function testRestoreOrCreateOnHasMany(): void
    {
        $user = User::create();
        $other = User::create();

        $post = $user->posts()->create(['title' => 'Draft']);
        $post->delete();
        $other->posts()->create(['title' => 'Draft'])->delete();

        $restored = $user->posts()->restoreOrCreate(['title' => 'Draft']);

        $this->assertTrue($restored->is($post));
        $this->assertFalse($restored->trashed());

        $created = $user->posts()->restoreOrCreate(['title' => 'Published']);

        $this->assertEquals($user->id, $created->user_id);
        $this->assertEquals($user->id, Post::where('title', 'Published')->value('user_id'));
    }

    public function testCreateOrRestoreOnHasMany(): void
    {
        $user = User::create();

        $created = $user->posts()->createOrRestore(['title' => 'Draft']);

        $this->assertEquals($user->id, $created->user_id);
        $this->assertEquals($user->id, Post::where('title', 'Draft')->value('user_id'));

        $created->delete();

        $restored = $user->posts()->createOrRestore(['id' => $created->id], ['title' => 'Draft']);

        $this->assertTrue($restored->is($created));
        $this->assertFalse($restored->trashed());
    }

    // REMOVED: testRestoreOrCreateOnHasManyThrough and testCreateOrRestoreOnHasManyThrough - a through relation
    // cannot link the row it makes, so it has no create form.

    public function testRestoreOrCreateOnBelongsToMany(): void
    {
        $user = User::create();

        $other = Role::create(['name' => 'other']);
        $other->delete();

        $editor = Role::create(['name' => 'editor']);
        $user->roles()->attach($editor);
        $editor->delete();

        $restored = $user->roles()->restoreOrCreate(['name' => 'editor']);

        $this->assertTrue($restored->is($editor));
        $this->assertFalse($editor->fresh()->trashed());
        $this->assertTrue($other->fresh()->trashed());

        $created = $user->roles()->restoreOrCreate(['name' => 'admin']);

        $this->assertTrue($user->roles()->whereKey($created->getKey())->exists());
    }

    public function testRestoreOrCreateOnBelongsToManyRestoresUnattachedModel(): void
    {
        $user = User::create();

        $role = Role::create(['name' => 'admin']);
        $role->delete();

        $restored = $user->roles()->restoreOrCreate(['name' => 'admin']);

        $this->assertTrue($restored->is($role));
        $this->assertFalse($role->fresh()->trashed());
        $this->assertSame(1, Role::withTrashed()->count());
        $this->assertTrue($user->roles()->whereKey($role->getKey())->exists());
    }

    public function testCreateOrRestoreOnBelongsToMany(): void
    {
        $user = User::create();

        $created = $user->roles()->createOrRestore(['name' => 'admin']);

        $this->assertTrue($user->roles()->whereKey($created->getKey())->exists());

        $user->roles()->detach($created);
        $created->delete();

        $restored = $user->roles()->createOrRestore(['id' => $created->id], ['name' => 'admin']);

        $this->assertTrue($restored->is($created));
        $this->assertFalse($restored->trashed());
        $this->assertTrue($user->roles()->whereKey($created->getKey())->exists());

        $restored->delete();
        $user->roles()->createOrRestore(['id' => $created->id], ['name' => 'admin']);

        $this->assertSame(1, $user->roles()->count());
    }

    public function testARowThatWasNotTrashedIsNotRestored(): void
    {
        $restored = [];
        Post::restored(function (Post $post) use (&$restored) {
            $restored[] = $post->title;
        });
        Role::restored(function (Role $role) use (&$restored) {
            $restored[] = $role->name;
        });

        $user = User::create();

        Post::query()->restoreOrCreate(['title' => 'Created by the builder']);
        Post::query()->createOrRestore(['title' => 'Created by the builder again']);
        $user->posts()->restoreOrCreate(['title' => 'Created through has many']);
        $user->posts()->createOrRestore(['title' => 'Created through has many again']);
        $user->posts()->restoreOrCreate(['title' => 'Created through has many']);
        $user->roles()->restoreOrCreate(['name' => 'created through belongs to many']);
        $user->roles()->createOrRestore(['name' => 'created through belongs to many again']);

        $this->assertSame([], $restored);

        $post = Post::query()->create(['title' => 'Trashed']);
        $post->delete();
        Post::query()->restoreOrCreate(['title' => 'Trashed']);

        $this->assertSame(['Trashed'], $restored);
    }

    #[TestWith(['forceCreateOrRestore'])]
    #[TestWith(['forceRestoreOrCreate'])]
    public function testAForceFormRestoresATrashedRowWhoseColumnsAreNotFillable(string $method): void
    {
        $user = User::create();

        $comment = GuardedComment::query()->{$method}(['body' => 'Draft'], ['user_id' => $user->id]);
        $this->assertTrue($comment->wasRecentlyCreated);

        foreach ([
            GuardedComment::query(),
            $user->hasMany(GuardedComment::class, 'user_id'),
        ] as $query) {
            $comment->delete();

            $restored = $query->{$method}(['body' => 'Draft']);

            $this->assertTrue($restored->is($comment));
            $this->assertFalse($restored->trashed());
        }

        $roles = $user->belongsToMany(GuardedRole::class, 'role_user', 'user_id', 'role_id', relation: 'roles');
        $role = $roles->{$method}(['name' => 'admin']);
        $roles->detach($role);
        $role->delete();

        $restored = (clone $roles)->{$method}(['id' => $role->id], ['name' => 'admin']);

        $this->assertTrue($restored->is($role));
        $this->assertFalse($restored->trashed());
        $this->assertSame(1, (clone $roles)->count());
    }
}

class User extends Model
{
    public bool $timestamps = false;

    protected array $guarded = [];

    /**
     * Get the user's posts.
     *
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /**
     * Get the user's comments.
     *
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * Get the user's roles.
     *
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }
}

class Post extends Model
{
    use SoftDeletes;

    public bool $timestamps = false;

    protected array $guarded = [];
}

class Comment extends Model
{
    use SoftDeletes;

    public bool $timestamps = false;

    protected array $guarded = [];
}

class Role extends Model
{
    use SoftDeletes;

    public bool $timestamps = false;

    protected array $guarded = [];
}

class GuardedCommentColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    public ?int $user_id;

    public string $body;

    #[DeletedAt]
    public ?CarbonImmutable $deleted_at;
}

#[UseColumns(GuardedCommentColumns::class)]
class GuardedComment extends Model
{
    use SoftDeletes;

    protected ?string $table = 'comments';
}

class GuardedRoleColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    public string $name;

    #[DeletedAt]
    public ?CarbonImmutable $deleted_at;
}

#[UseColumns(GuardedRoleColumns::class)]
class GuardedRole extends Model
{
    use SoftDeletes;

    protected ?string $table = 'roles';
}
