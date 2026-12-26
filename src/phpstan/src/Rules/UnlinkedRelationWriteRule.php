<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Rules;

use Hypervel\Database\Eloquent\Relations\BelongsToMany;
use Hypervel\Database\Eloquent\Relations\HasOneOrMany;
use Hypervel\Database\Eloquent\Relations\Relation;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\RegisteredRule;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\TypeUtils;

use function array_any;
use function array_values;
use function sprintf;

/**
 * Report a call on a relation to a builder method that builds or writes a row the relation cannot link.
 *
 * Relation::__call() throws for these methods, and reads the same list. A relation class that defines the
 * method itself links the row and is not reported. Relation carries a mixin of the builder, so PHPStan
 * would otherwise accept every one of these calls.
 *
 * @implements Rule<MethodCall>
 */
#[RegisteredRule(level: 0)]
class UnlinkedRelationWriteRule implements Rule
{
    /**
     * Create a new unlinked relation write rule instance.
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
        return MethodCall::class;
    }

    /**
     * Report the call for each relation it can run on that does not define the method.
     *
     * @param MethodCall $node
     *
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node->name instanceof Identifier || ! isset(Relation::UNLINKED_WRITES[$method = $node->name->toLowerString()])) {
            return [];
        }

        $errors = [];

        // Each member of a union is its own receiver.
        foreach (TypeUtils::flattenTypes($scope->getType($node->var)) as $receiver) {
            $classes = $receiver->getObjectClassReflections();

            // An intersection is one object, which has a method any of its types defines.
            if (array_any($classes, static fn (ClassReflection $class): bool => $class->hasNativeMethod($method))) {
                continue;
            }

            foreach ($classes as $class) {
                // A value typed as the base class may be a relation that defines the method.
                if (! $class->is(Relation::class) || ($class->getName() === Relation::class && $this->someRelationDefines($method))) {
                    continue;
                }

                // Two members of one relation class, such as the same relation of two models, are reported once.
                $errors[$class->getName()] ??= RuleErrorBuilder::message(sprintf(
                    $method === 'truncate'
                        ? '%s() on [%s] ignores the relation\'s constraints and empties the whole table. Call it on the related model\'s query(), or use delete() to remove the related rows.'
                        : '%s() on [%s] would build or write a row that is not linked to the parent model. Call it on the related model\'s query() for a row without the link.',
                    $node->name->toString(),
                    $class->getName(),
                ))->identifier('hypervel.unlinkedRelationWrite')->build();
            }
        }

        return array_values($errors);
    }

    /**
     * Determine whether one of the relations that link the rows they write defines the method.
     */
    private function someRelationDefines(string $method): bool
    {
        return $this->reflectionProvider->getClass(HasOneOrMany::class)->hasNativeMethod($method)
            || $this->reflectionProvider->getClass(BelongsToMany::class)->hasNativeMethod($method);
    }
}
