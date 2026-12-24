<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Rules;

use Hypervel\Database\Eloquent\Model;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\AutowiredParameter;
use PHPStan\DependencyInjection\RegisteredRule;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;
use PHPStan\Type\VerbosityLevel;

use function array_any;
use function sprintf;

/**
 * Report an object used as an array when its class does not implement ArrayAccess but can be extended.
 *
 * PHP throws for it. PHPStan reports a final class, but a class that can be extended is only "maybe"
 * to it, since a subclass could implement ArrayAccess, and it reports those from level 7 alone. Models
 * and the container are such classes, and neither has array access in Hypervel.
 *
 * @implements Rule<ArrayDimFetch>
 */
#[RegisteredRule(level: 0)]
class ObjectOffsetAccessRule implements Rule
{
    /**
     * Create a new object offset access rule instance.
     */
    public function __construct(
        #[AutowiredParameter(ref: '%reportMaybes%')]
        private bool $reportMaybes,
    ) {
    }

    /**
     * Get the node type the rule checks.
     */
    public function getNodeType(): string
    {
        return ArrayDimFetch::class;
    }

    /**
     * Report the offset when its object is not known to implement ArrayAccess and PHPStan stays silent.
     *
     * @param ArrayDimFetch $node
     *
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        // PHPStan reports these itself from level 7.
        if ($this->reportMaybes) {
            return [];
        }

        // A nullable object, such as the result of find(), still throws when it is not null.
        $type = TypeCombinator::removeNull($scope->getType($node->var));

        // "No" is a final class, which PHPStan reports from level 3.
        if (! $type->isObject()->yes() || ! $type->isOffsetAccessible()->maybe()) {
            return [];
        }

        // In a union, the value may be the member that can be used as an array.
        if (array_any(TypeUtils::flattenTypes($type), static fn (Type $member): bool => $member->isOffsetAccessible()->yes())) {
            return [];
        }

        $classes = $type->getObjectClassReflections();

        // A value typed as an interface or as any object is often an ArrayAccess class.
        if ($classes === [] || array_any($classes, static fn (ClassReflection $class): bool => $class->isInterface())) {
            return [];
        }

        $message = sprintf(
            'Cannot use %s as an array. It does not implement ArrayAccess, so PHP throws.',
            $type->describe(VerbosityLevel::typeOnly()),
        );

        // The guidance goes in the message rather than a tip, because several output formats drop tips.
        if ((new ObjectType(Model::class))->isSuperTypeOf($type)->yes()) {
            $message .= "\nRead a model's attribute as a property, such as \$model->name.";
        }

        return [
            RuleErrorBuilder::message($message)
                ->identifier('hypervel.objectOffsetAccess')
                ->build(),
        ];
    }
}
