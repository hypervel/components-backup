<?php

declare(strict_types=1);

namespace Hypervel\Tests\Database\Eloquent\JoinedModelQueryTest;

use Closure;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Tests\Database\Concerns\InteractsWithInMemoryConnection;
use Hypervel\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class JoinedModelQueryTest extends TestCase
{
    use InteractsWithInMemoryConnection;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = $this->useInMemoryConnection();

        $connection->statement('create table "users" ("id" integer primary key, "title" text not null)');
        $connection->statement('create table "posts" ("id" integer primary key, "user_id" integer not null, "title" text not null)');

        $connection->statement('insert into "users" ("id", "title") values (1, \'Editor\')');
        $connection->statement('insert into "posts" ("id", "user_id", "title") values (7, 1, \'First\')');
    }

    /**
     * @param Closure(Builder<Post>): array<string, mixed> $read
     */
    #[DataProvider('reads')]
    public function testAJoinedQueryThatNamesNoColumnsReadsOnlyTheModelsTable(Closure $read): void
    {
        $query = Post::query()->join('users', 'users.id', '=', 'posts.user_id');

        // With every table selected, the user's id and title would replace the post's.
        $this->assertSame(['id' => 7, 'user_id' => 1, 'title' => 'First'], $read($query));
        $this->assertNull($query->getQuery()->columns);
    }

    /**
     * @return iterable<string, array{Closure(Builder<Post>): array<string, mixed>}>
     */
    public static function reads(): iterable
    {
        yield 'get' => [static fn (Builder $query): array => $query->get()->sole()->getAttributes()];
        yield 'cursor' => [static fn (Builder $query): array => $query->cursor()->sole()->getAttributes()];
        yield 'as arrays' => [static fn (Builder $query): array => $query->asArray()->get()->sole()];
    }

    public function testAJoinedQueryKeepsTheColumnsItNames(): void
    {
        $post = Post::query()
            ->join('users', 'users.id', '=', 'posts.user_id')
            ->select('posts.*', 'users.title as author_title')
            ->sole();

        $this->assertSame(7, $post->id);
        $this->assertSame('Editor', $post->author_title);
    }
}

class PostColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    public int $user_id;

    public string $title;
}

#[UseColumns(PostColumns::class)]
class Post extends Model
{
    protected ?string $table = 'posts';
}
