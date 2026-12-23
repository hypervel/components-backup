<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Rules;

use Error;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\ColumnMap;
use Hypervel\Database\Eloquent\Model;
use LogicException;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\RegisteredRule;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

use function class_exists;

/**
 * Report a columns class, or a model declaring its columns, that Eloquent rejects when the model is first used.
 *
 * The declarations are read as Eloquent reads them, so the message is the one the model would throw.
 *
 * @implements Rule<InClassNode>
 */
#[RegisteredRule(level: 0)]
class ModelColumnsRule implements Rule
{
    /**
     * Get the node type the rule checks.
     */
    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * Report why Eloquent rejects the class's column declarations.
     *
     * @param InClassNode $node
     *
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $classReflection = $node->getClassReflection();
        $class = $classReflection->getName();
        $isColumnsClass = $classReflection->is(Columns::class) && $class !== Columns::class;

        if (! $isColumnsClass && ! $classReflection->is(Model::class)) {
            return [];
        }

        try {
            // Loading a class PHP cannot declare, such as one with an unknown interface, fails. PHPStan reports that.
            if (! class_exists($class)) {
                return [];
            }

            $isColumnsClass ? ColumnMap::fromClass($class) : $class::columnMap();
        } catch (LogicException $exception) {
            return [
                RuleErrorBuilder::message($exception->getMessage())
                    ->identifier('hypervel.modelColumns')
                    ->build(),
            ];
        } catch (Error) {
            return [];
        }

        return [];
    }
}
