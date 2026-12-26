<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Collectors;

use Hypervel\Container\Attributes\Singleton;
use Hypervel\Contracts\Queue\ShouldQueue;
use Hypervel\Database\Eloquent\Attributes\ObservedBy;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Foundation\Http\FormRequest;
use Hypervel\PHPStan\Reflection\ReflectionHelper;
use Hypervel\PHPStan\Reflection\SourceFiles;
use Hypervel\PHPStan\Rules\Coroutine\WorkerStateHelper;
use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\DependencyInjection\AutowiredService;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionNamedType;
use ReflectionParameter;

use function array_all;
use function array_any;
use function array_keys;
use function array_walk_recursive;
use function is_string;

/**
 * Collects the classes that are worker-lifetime roots by declaration, the request or operation
 * state their promoted constructor parameters keep, the lines of the constructor parameters the container
 * resolves, and the observers models register when they boot.
 *
 * @phpstan-type ClassFacts array{class: string, line: int, singleton: bool, queued: bool, formRequest: bool, captures: list<array{property: string, line: int, state: string}>, parameters: array<string, int>, observers: list<string>, events: list<string>}
 *
 * @implements Collector<InClassNode, ClassFacts>
 */
#[AutowiredService]
class WorkerStateClassCollector implements Collector
{
    /**
     * The events every model makes observable, as HasEvents::getObservableEvents() lists them.
     */
    private const array MODEL_EVENTS = [
        'retrieved', 'creating', 'created', 'updating', 'updated',
        'saving', 'saved', 'restoring', 'restored', 'replicating',
        'trashed', 'deleting', 'deleted', 'forceDeleting', 'forceDeleted',
    ];

    /**
     * The model methods that decide which #[ObservedBy] observers handle which events.
     */
    private const array OBSERVER_REGISTRATION = [
        'bootHasEvents', 'observe', 'resolveObserveAttributes', 'registerObserver', 'getObservableEvents',
    ];

    /**
     * Create a new collector instance.
     */
    public function __construct(
        private ReflectionProvider $reflectionProvider,
        private WorkerStateHelper $helper,
    ) {
    }

    /**
     * Get the node type the collector inspects.
     */
    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * Collect the class's root declarations, promoted state captures, resolved constructor parameters and model observers.
     *
     * @param InClassNode $node
     * @param DependencyTracker&Scope $scope
     *
     * @return null|ClassFacts
     */
    public function processNode(Node $node, Scope $scope): ?array
    {
        $class = $node->getClassReflection();

        if (! $this->helper->isEnabled() || ! $class->isClass()) {
            return null;
        }

        $concrete = ! $class->isAbstract();
        $singleton = $concrete && $class->getNativeReflection()->getAttributes(Singleton::class) !== [];
        $queued = $concrete && $class->is(ShouldQueue::class);
        $formRequest = $concrete && $class->is(FormRequest::class);
        $captures = [];

        $constructor = $node->getOriginalNode()->getMethod('__construct');

        // A constructor marked as boot-time or test-only keeps its parameters by design.
        $parameters = $constructor === null || $this->helper->getLifetimeAttribute($class->getNativeMethod('__construct')) !== null
            ? []
            : $constructor->params;

        foreach ($parameters as $parameter) {
            if ($parameter->flags === 0 || ! $parameter->var instanceof Variable || ! is_string($parameter->var->name)) {
                continue;
            }

            $state = $this->helper->getState($class->getNativeProperty($parameter->var->name)->getReadableType());

            if ($state !== null) {
                $captures[] = ['property' => $parameter->var->name, 'line' => $parameter->getStartLine(), 'state' => $state];
            }
        }

        [$observers, $events] = $concrete && $class->is(Model::class) ? $this->getObservers($class, $scope) : [[], []];

        // The container can only resolve a scoped value for a parameter typed as a class or given by an attribute.
        $injected = $concrete && array_any(
            $class->getNativeReflection()->getConstructor()?->getParameters() ?? [],
            static fn (ReflectionParameter $parameter): bool => $parameter->getAttributes() !== []
                || ($parameter->getType() instanceof ReflectionNamedType && ! $parameter->getType()->isBuiltin()),
        );

        if (! $singleton && ! $queued && ! $formRequest && ! $injected && $captures === [] && $observers === []) {
            return null;
        }

        $parameterLines = [];

        foreach ($injected ? $constructor->params ?? [] : [] as $parameter) {
            if ($parameter->var instanceof Variable && is_string($parameter->var->name)) {
                $parameterLines[$parameter->var->name] = $parameter->getStartLine();
            }
        }

        return [
            'class' => $class->getName(),
            'line' => $node->getStartLine(),
            'singleton' => $singleton,
            'queued' => $queued,
            'formRequest' => $formRequest,
            'captures' => $captures,
            'parameters' => $parameterLines,
            'observers' => $observers,
            'events' => $events,
        ];
    }

    /**
     * Get the observers #[ObservedBy] registers when the model boots, with the events they can handle.
     *
     * HasEvents registers them lazily at the model's first use, so the booted dispatcher lacks them.
     * A model that customizes the registration, or whose observable events are not constant, gets none.
     *
     * @param DependencyTracker&Scope $scope
     *
     * @return array{list<string>, list<string>}
     */
    private function getObservers(ClassReflection $model, Scope $scope): array
    {
        $observers = [];

        // resolveObserveAttributes() merges the attributes of each ancestor below Model and of the traits it uses.
        foreach ([$model, ...$model->getParents()] as $ancestor) {
            if ($ancestor->getName() === Model::class) {
                break;
            }

            foreach (ReflectionHelper::classAndTraits($ancestor) as $source) {
                foreach ($source->getNativeReflection()->getAttributes(ObservedBy::class) as $attribute) {
                    $arguments = $attribute->getArguments();

                    array_walk_recursive($arguments, static function (mixed $observer) use (&$observers): void {
                        if (is_string($observer)) {
                            $observers[$observer] = true;
                        }
                    });
                }

                // Exported nodes keep the argument expressions, not the values of constants they read.
                $files = SourceFiles::forAttributeArguments($this->reflectionProvider, $source, ObservedBy::class);

                // A trait's attribute is declared in the trait's own file.
                if ($source !== $ancestor && $source->getFileName() !== null) {
                    $files[] = $source->getFileName();
                }

                foreach ($files as $file) {
                    if ($file !== $scope->getFile()) {
                        $scope->trackFileDependency($file);
                    }
                }
            }
        }

        if ($observers === []
            || ! array_all(self::OBSERVER_REGISTRATION, static fn (string $method): bool => $model->getNativeMethod($method)->getDeclaringClass()->getName() === Model::class)) {
            return [[], []];
        }

        return [array_keys($observers), self::MODEL_EVENTS];
    }
}
