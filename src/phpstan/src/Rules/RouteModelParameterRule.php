<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Rules;

use Hypervel\Broadcasting\Broadcasters\Broadcaster;
use Hypervel\Broadcasting\BroadcastPoolProxy;
use Hypervel\Contracts\Broadcasting\Broadcaster as BroadcasterContract;
use Hypervel\Contracts\Container\ContextualAttribute;
use Hypervel\Contracts\Routing\Registrar;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Routing\RouteActionParameters;
use Hypervel\Routing\Router;
use Hypervel\Routing\RouteRegistrar;
use Hypervel\Support\Facades\Broadcast;
use Hypervel\Support\Facades\Route;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\RegisteredRule;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\TypeCombinator;

use function array_any;
use function array_map;
use function count;
use function explode;
use function in_array;
use function is_string;
use function str_contains;

/**
 * Report a route action or a broadcast channel callback that takes a model as a parameter.
 *
 * There is no route model binding, so the router and the broadcaster reject these when they first read the
 * signature, with the message reported here. An action is read from a closure, [Controller::class, 'method'],
 * 'Controller@method', the class name of an invokable controller, the 'uses' entry of an action array written
 * in the call, and the controller given to resource(), apiResource(), singleton(), apiSingleton() and their
 * plural forms. A resource controller is checked for every standard action it defines, whether or not only()
 * or except() leaves one out. A method named by a bare string under Route::controller() is not followed, and a
 * channel is reported only when its name is a constant string, since the message quotes it.
 *
 * @implements Rule<CallLike>
 */
#[RegisteredRule(level: 0)]
class RouteModelParameterRule implements Rule
{
    /**
     * The route registration methods that take an action, in lowercase.
     */
    private const array ROUTE_METHODS = ['get', 'post', 'put', 'patch', 'delete', 'options', 'query', 'any', 'match', 'fallback', 'addroute'];

    /**
     * The route registration methods that take one resource controller, in lowercase.
     */
    private const array RESOURCE_METHODS = ['resource', 'apiresource', 'singleton', 'apisingleton'];

    /**
     * The route registration methods that take a map of names to resource controllers, in lowercase.
     */
    private const array RESOURCE_MAP_METHODS = ['resources', 'apiresources', 'singletons', 'apisingletons'];

    /**
     * The controller methods a resource route can call.
     */
    private const array RESOURCE_ACTIONS = ['index', 'create', 'store', 'show', 'edit', 'update', 'destroy'];

    /**
     * Create a new route model parameter rule instance.
     */
    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {
    }

    /**
     * Get the node type the rule checks.
     */
    public function getNodeType(): string
    {
        return CallLike::class;
    }

    /**
     * Report each model-typed parameter of the action or channel callback the call registers.
     *
     * @param CallLike $node
     *
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node instanceof MethodCall && ! $node instanceof StaticCall || ! $node->name instanceof Identifier) {
            return [];
        }

        $name = $node->name->toLowerString();
        $isChannel = $name === 'channel';
        $isRoute = in_array($name, self::ROUTE_METHODS, true);
        $isResource = in_array($name, self::RESOURCE_METHODS, true);

        if (! $isChannel && ! $isRoute && ! $isResource && ! in_array($name, self::RESOURCE_MAP_METHODS, true)) {
            return [];
        }

        $arguments = $this->getArguments($node, $scope, $isChannel
            ? [BroadcasterContract::class, Broadcaster::class, BroadcastPoolProxy::class, Broadcast::class]
            : [Router::class, Registrar::class, RouteRegistrar::class, Route::class]);

        if ($isChannel) {
            return isset($arguments['channel'], $arguments['callback'])
                ? $this->checkChannel($arguments['channel']->value, $arguments['callback']->value, $scope)
                : [];
        }

        if ($isRoute) {
            return isset($arguments['action']) ? $this->checkAction($arguments['action']->value, $scope) : [];
        }

        $controllers = $arguments[$isResource ? 'controller' : 'resources'] ?? $arguments['singletons'] ?? null;

        if ($controllers === null) {
            return [];
        }

        $type = $scope->getType($controllers->value);
        $errors = [];

        foreach ($isResource ? $type->getConstantStrings() : $type->getIterableValueType()->getConstantStrings() as $controller) {
            foreach (self::RESOURCE_ACTIONS as $action) {
                $errors = [...$errors, ...$this->checkMethod($controller->getValue(), $action)];
            }
        }

        return $errors;
    }

    /**
     * Get the call's arguments by parameter name when one of the given classes declares the method.
     *
     * @param list<class-string> $receivers
     *
     * @return array<string, Arg>
     */
    private function getArguments(MethodCall|StaticCall $call, Scope $scope, array $receivers): array
    {
        $type = match (true) {
            $call instanceof MethodCall => $scope->getType($call->var),
            $call->class instanceof Name => $scope->resolveTypeByName($call->class),
            default => null,
        };
        $method = $type === null || ! $call->name instanceof Identifier ? null : $scope->getMethodReflection($type, $call->name->name);
        $class = $method?->getDeclaringClass();

        if ($class === null || ! array_any($receivers, static fn (string $receiver): bool => $class->is($receiver))) {
            return [];
        }

        $parameters = ParametersAcceptorSelector::selectFromArgs($scope, $call->getArgs(), $method->getVariants())->getParameters();
        $arguments = [];

        foreach ($call->getArgs() as $index => $argument) {
            $parameter = $argument->name?->toString() ?? ($parameters[$index] ?? null)?->getName();

            if ($parameter !== null) {
                $arguments[$parameter] = $argument;
            }
        }

        return $arguments;
    }

    /**
     * Check the action given to a route registration call: a closure, 'Controller@method', an invokable
     * controller's class name, a class and method pair, or an array that holds one of them under 'uses'.
     *
     * @return list<IdentifierRuleError>
     */
    private function checkAction(Expr $action, Scope $scope): array
    {
        if ($action instanceof Closure || $action instanceof ArrowFunction) {
            $errors = [];

            foreach ($this->getClosureModels($action, $scope, channel: false) as [$class, $parameter, $line]) {
                $errors[] = $this->error(RouteActionParameters::modelParameterMessage('a route closure', $class, $parameter), $line);
            }

            return $errors;
        }

        if ($action instanceof Array_) {
            foreach ($action->items as $item) {
                if ($item->key instanceof String_ && $item->key->value === 'uses') {
                    return $this->checkAction($item->value, $scope);
                }
            }
        }

        $type = $scope->getType($action);
        $errors = [];

        foreach ($type->getConstantStrings() as $string) {
            [$class, $method] = str_contains($string->getValue(), '@')
                ? explode('@', $string->getValue(), 2)
                : [$string->getValue(), '__invoke'];

            $errors = [...$errors, ...$this->checkMethod($class, $method)];
        }

        foreach ($type->getConstantArrays() as $array) {
            $values = $array->getValueTypes();

            if (! $array->isList()->yes() || count($values) !== 2) {
                continue;
            }

            foreach ($values[0]->getConstantStrings() as $class) {
                foreach ($values[1]->getConstantStrings() as $method) {
                    $errors = [...$errors, ...$this->checkMethod($class->getValue(), $method->getValue())];
                }
            }
        }

        return $errors;
    }

    /**
     * Check the callback given to a channel registration call.
     *
     * @return list<IdentifierRuleError>
     */
    private function checkChannel(Expr $channel, Expr $callback, Scope $scope): array
    {
        $patterns = $scope->getType($channel)->getConstantStrings();

        if (count($patterns) !== 1) {
            return [];
        }

        $pattern = $patterns[0]->getValue();
        $errors = [];

        // The first parameter of a channel callback is the user. The rest take channel values with no
        // container injection, so a contextual attribute does not excuse a model there.
        if ($callback instanceof Closure || $callback instanceof ArrowFunction) {
            foreach ($this->getClosureModels($callback, $scope, channel: true) as [$class, $parameter, $line]) {
                $errors[] = $this->error(Broadcaster::modelParameterMessage($pattern, $class, $parameter), $line);
            }

            return $errors;
        }

        foreach ($scope->getType($callback)->getConstantStrings() as $class) {
            foreach ($this->getMethodModels($class->getValue(), 'join', channel: true) as [$model, $parameter]) {
                $errors[] = $this->error(Broadcaster::modelParameterMessage($pattern, $model, $parameter));
            }
        }

        return $errors;
    }

    /**
     * Check the parameters of a controller method.
     *
     * @return list<IdentifierRuleError>
     */
    private function checkMethod(string $class, string $method): array
    {
        $errors = [];

        foreach ($this->getMethodModels($class, $method, channel: false) as [$model, $parameter, $action]) {
            $errors[] = $this->error(RouteActionParameters::modelParameterMessage($action, $model, $parameter));
        }

        return $errors;
    }

    /**
     * Get the model-typed parameters of a closure written in the call, each with its model, name and line.
     *
     * @return list<array{class-string<Model>, string, int}>
     */
    private function getClosureModels(ArrowFunction|Closure $closure, Scope $scope, bool $channel): array
    {
        $models = [];

        foreach ($closure->params as $index => $parameter) {
            $type = $parameter->type instanceof NullableType ? $parameter->type->type : $parameter->type;

            if (($channel && $index === 0) || ! $type instanceof Name || ! $parameter->var instanceof Variable || ! is_string($parameter->var->name)) {
                continue;
            }

            $class = $scope->resolveName($type);
            $attributes = [];

            foreach ($parameter->attrGroups as $group) {
                foreach ($group->attrs as $attribute) {
                    $attributes[] = $attribute->name->toString();
                }
            }

            if ($this->isModel($class) && ($channel || ! $this->hasContextualAttribute($attributes))) {
                $models[] = [$class, $parameter->var->name, $parameter->getStartLine()];
            }
        }

        return $models;
    }

    /**
     * Get the model-typed parameters of a method, each with its model, name and the method as the router names it.
     *
     * @return list<array{class-string<Model>, string, string}>
     */
    private function getMethodModels(string $class, string $method, bool $channel): array
    {
        if (! $this->reflectionProvider->hasClass($class) || ! $this->reflectionProvider->getClass($class)->hasNativeMethod($method)) {
            return [];
        }

        $reflection = $this->reflectionProvider->getClass($class)->getNativeMethod($method);
        $action = $reflection->getDeclaringClass()->getName() . '::' . $reflection->getName() . '()';
        $models = [];

        foreach ($reflection->getVariants()[0]->getParameters() as $index => $parameter) {
            // Only a single class is read, as the router reads it: a union is left to the container.
            $classes = TypeCombinator::removeNull($parameter->getNativeType())->getObjectClassNames();

            if (! ($channel && $index === 0)
                && count($classes) === 1
                && $this->isModel($classes[0])
                && ($channel || ! $this->hasContextualAttribute(array_map(static fn ($attribute): string => $attribute->getName(), $parameter->getAttributes())))) {
                $models[] = [$classes[0], $parameter->getName(), $action];
            }
        }

        return $models;
    }

    /**
     * Determine whether the class is an Eloquent model.
     *
     * @phpstan-assert-if-true class-string<Model> $class
     */
    private function isModel(string $class): bool
    {
        return $this->reflectionProvider->hasClass($class)
            && $this->reflectionProvider->getClass($class)->is(Model::class);
    }

    /**
     * Determine whether one of the attributes is contextual, so the container supplies the parameter's value.
     *
     * @param list<string> $attributes
     */
    private function hasContextualAttribute(array $attributes): bool
    {
        return array_any($attributes, fn (string $attribute): bool => $this->reflectionProvider->hasClass($attribute)
            && $this->reflectionProvider->getClass($attribute)->is(ContextualAttribute::class));
    }

    /**
     * Build the error for one model-typed parameter.
     */
    private function error(string $message, ?int $line = null): IdentifierRuleError
    {
        $error = RuleErrorBuilder::message($message)->identifier('hypervel.routeModelParameter');

        return ($line === null ? $error : $error->line($line))->build();
    }
}
