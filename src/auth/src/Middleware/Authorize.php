<?php

declare(strict_types=1);

namespace Hypervel\Auth\Middleware;

use Closure;
use Hypervel\Auth\Access\AuthorizationException;
use Hypervel\Auth\AuthenticationException;
use Hypervel\Contracts\Auth\Access\Gate;
use Hypervel\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;
use UnitEnum;

use function Hypervel\Support\enum_value;
use function implode;
use function sprintf;
use function str_contains;
use function trim;

class Authorize
{
    /**
     * Create a new middleware instance.
     */
    public function __construct(
        protected Gate $gate,
    ) {
    }

    /**
     * Specify the ability and models for the middleware.
     */
    public static function using(UnitEnum|string $ability, string ...$models): string
    {
        return static::class . ':' . implode(',', [enum_value($ability), ...$models]);
    }

    /**
     * Handle an incoming request.
     *
     * Unlike Laravel, the arguments after the ability are model class names only. Without route model
     * binding a route parameter is a plain value, not a model to authorize, so a fetched model is
     * authorized in the controller or in the form request's authorize() method.
     *
     * @throws AuthenticationException
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function handle(Request $request, Closure $next, string $ability, string ...$models): Response
    {
        foreach ($models as $index => $model) {
            $models[$index] = $model = trim($model);

            // A class name is taken as Laravel takes it: a name with a namespace.
            if (! str_contains($model, '\\')) {
                throw new InvalidArgumentException(sprintf(
                    'The can middleware takes model class names, so [%s] was rejected. Authorize a fetched model in the controller or in the form request.',
                    $model,
                ));
            }
        }

        $this->gate->authorize($ability, $models);

        return $next($request);
    }
}
