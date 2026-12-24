<?php

declare(strict_types=1);

namespace RouteModelParameters;

use App\Post;
use App\User;
use Hypervel\Container\Attributes\CurrentUser;
use Hypervel\Contracts\Broadcasting\Broadcaster;
use Hypervel\Http\Request;
use Hypervel\Routing\Router;
use Hypervel\Support\Facades\Broadcast;
use Hypervel\Support\Facades\Route;

class PostController
{
    public function index(Request $request): void
    {
    }

    public function show(Post $post): void
    {
    }

    public function update(Request $request, ?Post $post): void
    {
    }

    public function destroy(string $id): void
    {
    }

    public function mine(#[CurrentUser] User $user, int $id): void
    {
    }

    public function either(Post|User $model): void
    {
    }
}

class ShowPost
{
    public function __invoke(Post $post): void
    {
    }
}

class PostChannel
{
    public function join(User $user, Post $post): bool
    {
        return true;
    }
}

class KeyChannel
{
    public function join(User $user, int $postId): bool
    {
        return true;
    }
}

function routes(Router $router, string $pattern, Broadcaster $broadcaster): void
{
    Route::get('/posts/{post}', function (Post $post): void {
    });
    Route::get('/posts/{post}', fn (?Post $post) => null);
    Route::get('/posts/{post}', [PostController::class, 'show']);
    Route::put('/posts/{post}', PostController::class . '@update');
    Route::get('/posts/{post}', ShowPost::class);
    Route::get('/posts/{post}', ['middleware' => 'auth', 'uses' => [PostController::class, 'show']]);
    Route::get('/posts/{post}', ['uses' => function (Post $post): void {
    }]);
    $router->get('/posts/{post}', [PostController::class, 'show']);
    Route::middleware('auth')->get('/posts/{post}', [PostController::class, 'show']);
    Route::match(['GET', 'HEAD'], '/posts/{post}', action: [PostController::class, 'show']);
    Route::resource('posts', PostController::class);
    Route::apiResources(['posts' => PostController::class]);

    Broadcast::channel('posts.{post}', function (User $user, Post $post): bool {
        return true;
    });
    Broadcast::channel('posts.{post}', PostChannel::class);
    $broadcaster->channel('posts.{post}', fn (User $user, Post $post): bool => true);
    // A channel callback gets no container injection, so a contextual attribute does not excuse a model.
    Broadcast::channel('posts.{post}', fn (User $user, #[CurrentUser] Post $post): bool => true);

    Route::get('/posts/{id}', function (int $id, Request $request): void {
    });
    Route::get('/me', function (#[CurrentUser] User $user): void {
    });
    Route::get('/posts/{id}', [PostController::class, 'destroy']);
    Route::get('/posts/{id}', [PostController::class, 'mine']);
    Route::get('/posts/{id}', [PostController::class, 'either']);
    Route::get('/posts', [PostController::class, 'index']);
    Route::get('/posts/{id}', [PostController::class, 'missing']);
    Broadcast::channel('posts.{postId}', fn (User $user, int $postId): bool => true);
    Broadcast::channel('posts.{postId}', KeyChannel::class);
    Broadcast::channel($pattern, fn (User $user, Post $post): bool => true);
}
