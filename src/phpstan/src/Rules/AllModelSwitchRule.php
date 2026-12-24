<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Rules;

use Hypervel\Database\Eloquent\Model;
use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\RegisteredRule;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

use function sprintf;

/**
 * Report a switch that applies to every model called on one model class.
 *
 * User::withoutEvents() reads as muting the events of users and mutes every model, so the model
 * throws for it, with the message reported here. A call through static, self or \$this inside the
 * base model itself is not reported: it may run for the base model.
 *
 * @implements Rule<CallLike>
 */
#[RegisteredRule(level: 0)]
class AllModelSwitchRule implements Rule
{
    /**
     * The switches that apply to every model, by lowercase name.
     */
    private const array METHODS = [
        'withoutevents' => 'withoutEvents',
        'withoutbroadcasting' => 'withoutBroadcasting',
    ];

    /**
     * Create a new all-model switch rule instance.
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
     * Report the call when every class it can be made on is a model other than the base model.
     *
     * @param CallLike $node
     *
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! ($node instanceof MethodCall || $node instanceof StaticCall) || ! $node->name instanceof Identifier) {
            return [];
        }

        $method = self::METHODS[$node->name->toLowerString()] ?? null;

        if ($method === null) {
            return [];
        }

        $classes = $this->receiverClasses($node, $scope);

        if ($classes === []) {
            return [];
        }

        $errors = [];

        foreach ($classes as $class) {
            if (! $class->is(Model::class) || $class->getName() === Model::class) {
                return [];
            }

            $errors[] = RuleErrorBuilder::message(sprintf(
                '%1$s() applies to every model, not only [%2$s]. Call it as Model::%1$s().',
                $method,
                $class->getName(),
            ))->identifier('hypervel.allModelSwitch')->build();
        }

        return $errors;
    }

    /**
     * Get the classes the call can be made on.
     *
     * @return list<ClassReflection>
     */
    private function receiverClasses(MethodCall|StaticCall $node, Scope $scope): array
    {
        if ($node instanceof MethodCall) {
            return $scope->getType($node->var)->getObjectClassReflections();
        }

        if ($node->class instanceof Name) {
            // parent forwards the class the method was called on, as self and static do, so the
            // model sees the calling class and never the parent the name resolves to.
            if ($node->class->toLowerString() === 'parent') {
                $class = $scope->getClassReflection();

                return $class === null ? [] : [$class];
            }

            $name = $scope->resolveName($node->class);

            return $this->reflectionProvider->hasClass($name)
                ? [$this->reflectionProvider->getClass($name)]
                : [];
        }

        $type = $scope->getType($node->class);

        return ($type->isClassString()->yes() ? $type->getClassStringObjectType() : $type)->getObjectClassReflections();
    }
}
