<?php

declare(strict_types=1);

namespace RemovedRouteBindingMethods;

use App\Post;
use App\User;
use Hypervel\Contracts\Routing\Registrar;
use Hypervel\Foundation\Auth\Access\AuthorizesRequests;
use Hypervel\Http\Resources\Json\JsonResource;
use Hypervel\Routing\Route;
use Hypervel\Routing\Router;
use Hypervel\Support\Facades\Route as RouteFacade;

class PostController
{
    use AuthorizesRequests;

    public function __construct()
    {
        $this->authorizeResource(Post::class, 'post');
    }
}

function testRouteModelBinding(Router $router, Route $route, User $user, JsonResource $resource, Registrar $registrar): void
{
    RouteFacade::bind('post', fn (string $value): ?Post => Post::query()->find($value));
    RouteFacade::model('post', Post::class);
    $router->substituteBindings($route);
    RouteFacade::scopeBindings();
    $route->withTrashed();
    $route->missing(fn () => null);
    RouteFacade::resource('posts', PostController::class)->scoped(['post' => 'slug']);
    $user->getRouteKey();
    $user->getRouteKeyName();
    $resource->resolveRouteBinding('1');
    $registrar->softDeletableResources(['posts' => PostController::class]);
}
