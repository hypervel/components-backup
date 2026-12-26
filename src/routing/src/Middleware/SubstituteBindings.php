<?php

declare(strict_types=1);

namespace Hypervel\Routing\Middleware;

use Closure;
use Hypervel\Contracts\Routing\Registrar;
use Hypervel\Http\Request;
use Hypervel\Routing\Exceptions\BackedEnumCaseNotFoundException;
use Symfony\Component\HttpFoundation\Response;

class SubstituteBindings
{
    /**
     * The router instance.
     */
    protected Registrar $router;

    /**
     * Create a new bindings substitutor.
     */
    public function __construct(Registrar $router)
    {
        $this->router = $router;
    }

    /**
     * Handle an incoming request.
     *
     * Unlike Laravel, this binds backed enums only: there is no route model binding.
     *
     * @throws BackedEnumCaseNotFoundException
     */
    public function handle(Request $request, Closure $next): Response
    {
        // @phpstan-ignore argument.type (route middleware runs for a matched route)
        $this->router->substituteImplicitBindings($request->route());

        return $next($request);
    }
}
