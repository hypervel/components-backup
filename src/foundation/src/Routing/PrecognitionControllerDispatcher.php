<?php

declare(strict_types=1);

namespace Hypervel\Foundation\Routing;

use Hypervel\Http\Exceptions\HttpResponseException;
use Hypervel\Http\Response;
use Hypervel\Routing\ControllerDispatcher;
use Hypervel\Routing\Route;
use Hypervel\Routing\RouteSignatureParameters;
use ReflectionClass;
use RuntimeException;

class PrecognitionControllerDispatcher extends ControllerDispatcher
{
    /**
     * Dispatch a request to a given controller and method.
     */
    public function dispatch(Route $route, mixed $controller, string $method): mixed
    {
        $this->ensureMethodExists($controller, $method);

        $this->resolveParameters($route, $controller, $method);

        throw new HttpResponseException(new Response(status: 204, headers: ['Precognition-Success' => 'true']));
    }

    /**
     * Ensure that the given method exists on the controller.
     *
     * @return $this
     *
     * @throws RuntimeException
     */
    protected function ensureMethodExists(object $controller, string $method): static
    {
        if (RouteSignatureParameters::resolveActionMethod(new ReflectionClass($controller), $method) !== null) {
            return $this;
        }

        $class = $controller::class;

        throw new RuntimeException("Attempting to predict the outcome of the [{$class}::{$method}()] method but the method is not defined.");
    }
}
