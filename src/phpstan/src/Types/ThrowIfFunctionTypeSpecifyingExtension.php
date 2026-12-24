<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Types;

use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\Scope;
use PHPStan\Analyser\SpecifiedTypes;
use PHPStan\Analyser\TypeSpecifier;
use PHPStan\Analyser\TypeSpecifierAwareExtension;
use PHPStan\Analyser\TypeSpecifierContext;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Type\FunctionTypeSpecifyingExtension;

class ThrowIfFunctionTypeSpecifyingExtension implements FunctionTypeSpecifyingExtension, TypeSpecifierAwareExtension
{
    private TypeSpecifier $typeSpecifier;

    /**
     * Create an extension for throw_if(), or for throw_unless() when negated.
     */
    public function __construct(private bool $negate)
    {
    }

    /**
     * Determine whether the call is a statement-level call of the helper.
     */
    public function isFunctionSupported(
        FunctionReflection $functionReflection,
        FuncCall $node,
        TypeSpecifierContext $context,
    ): bool {
        return $functionReflection->getName() === ($this->negate ? 'throw_unless' : 'throw_if') && $context->null();
    }

    /**
     * Narrow the condition to the outcome that lets the call return.
     */
    public function specifyTypes(
        FunctionReflection $functionReflection,
        FuncCall $node,
        Scope $scope,
        TypeSpecifierContext $context,
    ): SpecifiedTypes {
        $args = $node->getArgs();

        // Hypervel: an unpacked first argument is the whole argument array, not the condition.
        if ($args === [] || $args[0]->unpack) {
            return new SpecifiedTypes;
        }

        $context = $this->negate ? TypeSpecifierContext::createTruthy() : TypeSpecifierContext::createFalsey();

        return $this->typeSpecifier->specifyTypesInCondition($scope, $args[0]->value, $context);
    }

    /**
     * Set the type specifier used to narrow the condition.
     */
    public function setTypeSpecifier(TypeSpecifier $typeSpecifier): void
    {
        $this->typeSpecifier = $typeSpecifier;
    }
}
