<?php

declare(strict_types=1);

namespace Hypervel\Tests\Auth;

use App\Models\Comment;
use Hypervel\Auth\Access\AuthorizationException;
use Hypervel\Auth\Access\Gate;
use Hypervel\Auth\Middleware\Authorize;
use Hypervel\Container\Container;
use Hypervel\Contracts\Auth\Access\Gate as GateContract;
use Hypervel\Contracts\Routing\Registrar;
use Hypervel\Events\Dispatcher;
use Hypervel\Http\Request;
use Hypervel\Routing\CallableDispatcher;
use Hypervel\Routing\Contracts\CallableDispatcher as CallableDispatcherContract;
use Hypervel\Routing\Router;
use Hypervel\Tests\Auth\Fixtures\AbilitiesEnum;
use Hypervel\Tests\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use stdClass;

class AuthorizeMiddlewareTest extends TestCase
{
    protected Container $container;

    protected stdClass $user;

    protected Router $router;

    /**
     * Set up the authorization services.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->user = new stdClass;

        Container::setInstance($this->container = new Container);

        $this->container->singleton(GateContract::class, function (): Gate {
            return new Gate($this->container, function (): stdClass {
                return $this->user;
            });
        });

        $this->router = new Router(new Dispatcher, $this->container);

        $this->container->bind(CallableDispatcherContract::class, fn (Container $app): CallableDispatcher => new CallableDispatcher($app));

        $this->container->instance(Registrar::class, $this->router);
    }

    public function testItCanGenerateDefinitionViaStaticMethod(): void
    {
        $signature = Authorize::using('ability');
        $this->assertSame('Hypervel\Auth\Middleware\Authorize:ability', $signature);

        $signature = Authorize::using('ability', Comment::class);
        $this->assertSame('Hypervel\Auth\Middleware\Authorize:ability,App\Models\Comment', $signature);

        $signature = Authorize::using('ability', 'App\Models\Post', Comment::class);
        $this->assertSame('Hypervel\Auth\Middleware\Authorize:ability,App\Models\Post,App\Models\Comment', $signature);
    }

    public function testUsingWithBackedEnum(): void
    {
        $result = Authorize::using(AbilitiesEnum::ViewDashboard);

        $this->assertSame(Authorize::class . ':view-dashboard', $result);
    }

    public function testUsingWithBackedEnumAndModels(): void
    {
        $result = Authorize::using(AbilitiesEnum::ViewDashboard, 'App\Models\User');

        $this->assertSame(Authorize::class . ':view-dashboard,App\Models\User', $result);
    }

    public function testUsingWithUnitEnum(): void
    {
        $result = Authorize::using(AuthorizeMiddlewareTestUnitEnum::ManageUsers);

        $this->assertSame(Authorize::class . ':ManageUsers', $result);
    }

    public function testUsingWithUnitEnumAndModels(): void
    {
        $result = Authorize::using(AuthorizeMiddlewareTestUnitEnum::ViewReports, 'App\Models\Report');

        $this->assertSame(Authorize::class . ':ViewReports,App\Models\Report', $result);
    }

    public function testUsingWithIntBackedEnum(): void
    {
        $result = Authorize::using(AuthorizeMiddlewareTestIntBackedEnum::CreatePost);

        $this->assertSame(Authorize::class . ':1', $result);
    }

    public function testUsingWithStringAbilityAndMultipleModels(): void
    {
        $result = Authorize::using('transfer', 'App\Models\Account', 'App\Models\User');

        $this->assertSame(Authorize::class . ':transfer,App\Models\Account,App\Models\User', $result);
    }

    public function testSimpleAbilityUnauthorized(): void
    {
        $this->expectExceptionObject(new AuthorizationException('This action is unauthorized.'));

        $this->gate()->define('view-dashboard', function (stdClass $user, mixed $additional = null): bool {
            $this->assertNull($additional);

            return false;
        });

        $this->router->get('dashboard', [
            'middleware' => Authorize::class . ':view-dashboard',
            'uses' => function (): string {
                return 'success';
            },
        ]);

        $this->router->dispatch(Request::create('dashboard', 'GET'));
    }

    public function testSimpleAbilityAuthorized(): void
    {
        $this->gate()->define('view-dashboard', function (stdClass $user): bool {
            return true;
        });

        $this->router->get('dashboard', [
            'middleware' => Authorize::class . ':view-dashboard',
            'uses' => function (): string {
                return 'success';
            },
        ]);

        $response = $this->router->dispatch(Request::create('dashboard', 'GET'));

        $this->assertSame('success', $response->content());
    }

    // REMOVED: The middleware no longer takes quoted strings, the null literal or route parameter names
    // after the ability, so the tests of each form are replaced by the rejection test below.

    #[TestWith(['"some string"'])]
    #[TestWith(['null'])]
    #[TestWith(['post'])]
    public function testAnArgumentThatIsNotAClassNameIsRejected(string $argument): void
    {
        $this->gate()->define('view-comments', fn (stdClass $user): bool => true);

        $this->router->get('posts/{post}/comments', [
            'middleware' => Authorize::class . ':view-comments,' . $argument,
            'uses' => function (): string {
                return 'success';
            },
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The can middleware takes model class names, so [' . $argument . '] was rejected.');

        $this->router->dispatch(Request::create('posts/1/comments', 'GET'));
    }

    public function testSimpleAbilityWithBackedEnumParameter(): void
    {
        $this->gate()->define('view-dashboard', function (stdClass $user): bool {
            return true;
        });

        $this->router->middleware(Authorize::using(AbilitiesEnum::ViewDashboard))->get('dashboard', [
            'uses' => function (): string {
                return 'success';
            },
        ]);

        $response = $this->router->dispatch(Request::create('dashboard', 'GET'));

        $this->assertSame('success', $response->content());
    }

    public function testModelTypeUnauthorized(): void
    {
        $this->expectExceptionObject(new AuthorizationException('This action is unauthorized.'));

        $this->gate()->define('create', function (stdClass $user, string $model): bool {
            $this->assertSame('App\User', $model);

            return false;
        });

        $this->router->get('users/create', [
            'middleware' => Authorize::class . ':create,App\User',
            'uses' => function (): string {
                return 'success';
            },
        ]);

        $this->router->dispatch(Request::create('users/create', 'GET'));
    }

    public function testModelTypeAuthorized(): void
    {
        $this->gate()->define('create', function (stdClass $user, string $model): bool {
            $this->assertSame('App\User', $model);

            return true;
        });

        $this->router->get('users/create', [
            'middleware' => Authorize::class . ':create,App\User',
            'uses' => function (): string {
                return 'success';
            },
        ]);

        $response = $this->router->dispatch(Request::create('users/create', 'GET'));

        $this->assertSame('success', $response->content());
    }

    /**
     * Get the Gate instance from the container.
     */
    protected function gate(): GateContract
    {
        return $this->container->make(GateContract::class);
    }
}

enum AuthorizeMiddlewareTestUnitEnum
{
    case ManageUsers;
    case ViewReports;
}

enum AuthorizeMiddlewareTestIntBackedEnum: int
{
    case CreatePost = 1;
    case DeletePost = 2;
}
