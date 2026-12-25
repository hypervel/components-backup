<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Rules;

use Hypervel\Database\Eloquent\Attributes\UseFactory;
use Hypervel\Database\Eloquent\Model;
use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\RegisteredRule;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

use function in_array;
use function sprintf;

/**
 * Report factory() called on a model that names no factory.
 *
 * Model::factory() reads #[UseFactory] from the called class alone and throws without it, with the
 * message reported here. Only a call whose class is known exactly is reported: a class name, or static,
 * self and parent in a final class. A subclass reached through static may name a factory of its own.
 *
 * @implements Rule<StaticCall>
 */
#[RegisteredRule(level: 0)]
class ModelFactoryRule implements Rule
{
    /**
     * Create a new model factory rule instance.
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
        return StaticCall::class;
    }

    /**
     * Report the call when the model it is made on names no factory.
     *
     * @param StaticCall $node
     *
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node->name instanceof Identifier || $node->name->toLowerString() !== 'factory' || ! $node->class instanceof Name) {
            return [];
        }

        if (in_array($node->class->toLowerString(), ['static', 'self', 'parent'], true)) {
            $class = $scope->getClassReflection();

            if ($class === null || ! $class->isFinal()) {
                return [];
            }
        } else {
            $name = $scope->resolveName($node->class);

            if (! $this->reflectionProvider->hasClass($name)) {
                return [];
            }

            $class = $this->reflectionProvider->getClass($name);
        }

        // A model that uses HasFactory, or defines factory() itself, decides on its own.
        if (! $class->is(Model::class)
            || $class->getNativeReflection()->getMethod('factory')->getDeclaringClass()->getName() !== Model::class
            || $class->getNativeReflection()->getAttributes(UseFactory::class) !== []) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'The model [%s] names no factory. Add #[UseFactory] with its factory class to the model.',
                $class->getName(),
            ))->identifier('hypervel.modelFactory')->build(),
        ];
    }
}
