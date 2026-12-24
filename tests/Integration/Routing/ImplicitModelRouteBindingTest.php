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
use Hypervel\Testbench\Concerns\InteractsWithPublishedFiles;
use Hypervel\Testbench\TestCase;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;

use function sprintf;

#[WithConfig('app.key', 'AckfSECXIvnK5r28GVIWUAxmbBSjTsmF')]
#[WithConfig('database.default', 'testing')]
class ImplicitModelRouteBindingTest extends TestCase
{
    use InteractsWithPublishedFiles;

    protected $files = [
        'routes/testbench.php',
    ];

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
    // withTrashed() on a route or {parameter:field}. The tests below cover what replaces them.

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

    #[TestWith(['abc'])]
    #[TestWith(['01'])]
    #[TestWith(['+1'])]
    #[TestWith(['1.5'])]
    #[TestWith(['9223372036854775808'])]
    public function testARouteValueThatIsNotAWholeNumberIsNotFoundForAnIntParameter(string $value): void
    {
        Route::get('/closure/{id}', fn (int $id) => ['id' => $id]);
        Route::get('/controller/{id}', [ImplicitBindingController::class, 'show']);
        Route::get('/page/{page?}', fn (int $page = 1) => ['page' => $page]);

        $this->getJson('/closure/12')->assertOk()->assertExactJson(['id' => 12]);
        $this->getJson("/closure/{$value}")->assertNotFound();

        $this->getJson('/controller/12')->assertOk()->assertExactJson(['id' => 12]);
        $this->getJson("/controller/{$value}")->assertNotFound();

        $this->getJson('/page')->assertOk()->assertExactJson(['page' => 1]);
        $this->getJson('/page/2')->assertOk()->assertExactJson(['page' => 2]);
        $this->getJson("/page/{$value}")->assertNotFound();
    }

    #[TestWith(['abc'])]
    #[TestWith(['01.5'])]
    #[TestWith(['+1.5'])]
    #[TestWith(['1.'])]
    #[TestWith(['.5'])]
    #[TestWith(['1e3'])]
    public function testARouteValueThatIsNotAPlainNumberIsNotFoundForAFloatParameter(string $value): void
    {
        Route::get('/price/{price}', fn (float $price) => ['price' => $price]);
        Route::get('/rate/{rate?}', fn (?float $rate = null) => ['rate' => $rate]);

        $this->getJson('/price/12.50')->assertOk()->assertExactJson(['price' => 12.5]);
        $this->getJson('/price/-3')->assertOk()->assertExactJson(['price' => -3]);
        $this->getJson("/price/{$value}")->assertNotFound();

        $this->getJson('/rate')->assertOk()->assertExactJson(['rate' => null]);
        $this->getJson("/rate/{$value}")->assertNotFound();
    }

    #[TestWith(['true'])]
    #[TestWith(['false'])]
    #[TestWith(['yes'])]
    #[TestWith(['2'])]
    #[TestWith(['01'])]
    public function testARouteValueThatIsNotOneOrZeroIsNotFoundForABoolParameter(string $value): void
    {
        Route::get('/active/{active}', fn (bool $active) => ['active' => $active]);

        $this->getJson('/active/1')->assertOk()->assertExactJson(['active' => true]);
        $this->getJson('/active/0')->assertOk()->assertExactJson(['active' => false]);
        $this->getJson("/active/{$value}")->assertNotFound();
    }

    public function testAModelTypedClosureParameterIsRejected(): void
    {
        Route::get('/user/{user}', fn (ImplicitBindingUser $user) => $user); // @phpstan-ignore hypervel.routeModelParameter (The test checks that the action is rejected.)

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(sprintf(
            'Route model binding is not supported, so [a route closure] cannot take the model [%s] as $user. Take the route value and query for the model, as in ImplicitBindingUser::query()->find($id) ?? abort(404).',
            ImplicitBindingUser::class,
        ));

        $this->withoutExceptionHandling()->get('/user/1');
    }

    public function testAModelTypedControllerParameterIsRejected(): void
    {
        Route::get('/user/{user}', [ImplicitBindingController::class, 'bound']); // @phpstan-ignore hypervel.routeModelParameter (The test checks that the action is rejected.)

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(sprintf(
            'Route model binding is not supported, so [%s::bound()] cannot take the model [%s] as $user.',
            ImplicitBindingController::class,
            ImplicitBindingUser::class,
        ));

        $this->withoutExceptionHandling()->get('/user/1');
    }

    public function testAParameterWithABindingFieldIsRejected(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The route [comment/{comment:slug}] uses the parameter [{comment:slug}], but route model binding is not supported. Write {comment} and query by [slug] in the controller.');

        Route::get('/comment/{comment:slug}', fn (string $comment) => $comment);
    }
}

class ImplicitBindingController
{
    /**
     * Return the route value the action received.
     *
     * @return array{id: int}
     */
    public function show(int $id): array
    {
        return ['id' => $id];
    }

    /**
     * Take a model where a route value is expected.
     */
    public function bound(ImplicitBindingUser $user): ImplicitBindingUser
    {
        return $user;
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
