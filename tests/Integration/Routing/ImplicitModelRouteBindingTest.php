<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Routing\ImplicitModelRouteBindingTest;

use Hypervel\Database\Eloquent\Concerns\HasUlids;
use Hypervel\Database\Eloquent\Concerns\HasUuids;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\SoftDeletes;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Support\Facades\Route;
use Hypervel\Support\Facades\Schema;
use Hypervel\Testbench\Attributes\WithConfig;
use Hypervel\Testbench\TestCase;

#[WithConfig('app.key', 'AckfSECXIvnK5r28GVIWUAxmbBSjTsmF')]
#[WithConfig('database.default', 'testing')]
class ImplicitModelRouteBindingTest extends TestCase
{
    protected function defineDatabaseMigrations(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('user_id');
            $table->timestamps();
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('slug');
            $table->integer('post_id');
            $table->timestamps();
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug');
            $table->integer('user_id');
            $table->timestamps();
        });

        $this->beforeApplicationDestroyed(function () {
            Schema::dropIfExists('users');
            Schema::dropIfExists('posts');
            Schema::dropIfExists('tags');
            Schema::dropIfExists('comments');
        });
    }

    // REMOVED: every upstream test in this file - Hypervel has no route model binding, scoped bindings,
    // withTrashed() on a route or {parameter:field}. The tests below cover what replaces them. The values a
    // typed parameter accepts and the rejected model parameter are in RouteActionParametersTest, and the
    // rejected binding field is in RoutingRouteTest.

    public function testAnActionQueriesForTheModelItsRouteNames(): void
    {
        $user = ImplicitBindingUser::create(['name' => 'Dries']);
        $deleted = ImplicitBindingUser::create(['name' => 'Taylor']);
        $deleted->delete();

        Route::post('/user/{id}', fn (int $id) => ImplicitBindingUser::query()->find($id) ?? abort(404))->middleware(['web']);
        Route::post('/trashed-user/{id}', fn (int $id) => ImplicitBindingUser::query()->withTrashed()->find($id) ?? abort(404))->middleware(['web']);

        $this->postJson("/user/{$user->id}")->assertOk()->assertJson(['id' => $user->id, 'name' => 'Dries']);
        $this->postJson("/user/{$deleted->id}")->assertNotFound();
        $this->postJson("/trashed-user/{$deleted->id}")->assertOk()->assertJson(['id' => $deleted->id, 'name' => 'Taylor']);
        $this->postJson('/user/999')->assertNotFound();
    }

    public function testAnActionFetchesAChildThroughItsParent(): void
    {
        $user = ImplicitBindingUser::create(['name' => 'Dries']);
        $post = $user->posts()->create();
        $otherPost = ImplicitBindingPost::create(['user_id' => $user->id + 1]);

        Route::get('/user/{user}/post/{post}', function (int $user, int $post) {
            $user = ImplicitBindingUser::query()->find($user) ?? abort(404);

            return $user->posts()->find($post) ?? abort(404);
        });

        $this->getJson("/user/{$user->id}/post/{$post->id}")->assertOk()->assertJson(['id' => $post->id]);
        $this->getJson("/user/{$user->id}/post/{$otherPost->id}")->assertNotFound();
    }

    public function testAKeyThatIsNotAUniqueIdentifierIsNotFound(): void
    {
        $comment = ImplicitBindingComment::create(['slug' => 'slug', 'user_id' => 1]);
        $tag = ImplicitBindingTag::create(['slug' => 'slug', 'post_id' => 1]);

        Route::get('/comment/{id}', fn (string $id) => ImplicitBindingComment::query()->find($id) ?? abort(404));
        Route::get('/tag/{id}', fn (string $id) => ImplicitBindingTag::query()->find($id) ?? abort(404));

        $this->getJson("/comment/{$comment->id}")->assertOk()->assertJson(['id' => $comment->id]);
        $this->getJson('/comment/not-a-uuid')->assertNotFound();
        $this->getJson("/tag/{$tag->id}")->assertOk()->assertJson(['id' => $tag->id]);
        $this->getJson('/tag/not-a-ulid')->assertNotFound();
    }
}

class ImplicitBindingUser extends Model
{
    use SoftDeletes;

    protected ?string $table = 'users';

    protected array $fillable = ['name'];

    public function posts()
    {
        return $this->hasMany(ImplicitBindingPost::class, 'user_id');
    }
}

class ImplicitBindingPost extends Model
{
    protected ?string $table = 'posts';

    protected array $fillable = ['user_id'];
}

class ImplicitBindingTag extends Model
{
    use HasUlids;

    protected ?string $table = 'tags';

    protected array $fillable = ['slug', 'post_id'];
}

class ImplicitBindingComment extends Model
{
    use HasUuids;

    protected ?string $table = 'comments';

    protected array $fillable = ['slug', 'user_id'];
}
