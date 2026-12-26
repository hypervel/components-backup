<?php

declare(strict_types=1);

namespace Hypervel\Tests\Database\Eloquent\Relations\AggregateLoadingTest;

use Hypervel\Database\Eloquent\Attributes\Scope;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Casts\Attribute;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\Fillable;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Tests\Database\Concerns\InteractsWithInMemoryConnection;
use Hypervel\Tests\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;

class AggregateLoadingTest extends TestCase
{
    use InteractsWithInMemoryConnection;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = $this->useInMemoryConnection();

        $connection->statement('create table "users" ("id" integer primary key, "name" text not null)');
        $connection->statement('create table "posts" ("id" integer primary key, "user_id" integer not null, "votes" integer not null)');

        $connection->statement('insert into "users" ("id", "name") values (1, \'Ann\'), (2, \'Bob\')');
        $connection->statement('insert into "posts" ("id", "user_id", "votes") values (1, 1, 2), (2, 1, 3)');
    }

    public function testAggregatesLoadOntoAModelThatDeclaresItsColumns(): void
    {
        $users = User::query()->orderBy('id')->get();
        $users[0]->name = 'Anna';

        $users->loadCount('posts')->loadSum('posts', 'votes')->loadExists('posts');

        $this->assertSame(2, $users[0]->posts_count);
        $this->assertSame(5, $users[0]->posts_sum_votes);
        $this->assertTrue($users[0]->posts_exists);
        $this->assertSame(0, $users[1]->posts_count);
        $this->assertFalse($users[1]->posts_exists);

        // A loaded aggregate is not a change, and a change that was waiting is still waiting.
        $this->assertSame(['name' => 'Anna'], $users[0]->getDirty());
        $this->assertSame([], $users[1]->getDirty());
    }

    #[TestWith(['posts as name', 'a column'])]
    #[TestWith(['posts as display_name', 'an accessor'])]
    #[TestWith(['posts as posts', 'a relation'])]
    public function testAnAggregateAliasThatTheModelAlreadyUsesIsRejected(string $relation, string $kind): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("is {$kind} of [" . User::class . ']');

        User::query()->withCount($relation);
    }

    public function testAnAggregateAliasCanBeTheNameOfAMethodThatIsNotARelation(): void
    {
        $user = User::query()->withCount('posts as popular')->findOrFail(1);

        $this->assertSame(2, $user->popular);
    }
}

class UserColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    #[Fillable]
    public string $name;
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
     * Get the name shown for the user.
     *
     * @return Attribute<string, never>
     */
    protected function displayName(): Attribute
    {
        return Attribute::get(fn (): string => 'User ' . $this->name);
    }

    /**
     * Keep the users whose posts have votes.
     *
     * @param Builder<static> $query
     */
    #[Scope]
    protected function popular(Builder $query): void
    {
        $query->whereHas('posts', fn (Builder $posts) => $posts->where('votes', '>', 0));
    }
}

class PostColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    public int $user_id;

    public int $votes;
}

#[UseColumns(PostColumns::class)]
class Post extends Model
{
    protected ?string $table = 'posts';
}
