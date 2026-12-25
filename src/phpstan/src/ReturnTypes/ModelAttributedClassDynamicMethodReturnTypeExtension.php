<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\ReturnTypes;

use Hypervel\Database\Eloquent\Model;
use Hypervel\PHPStan\Methods\BuilderHelper;
use Hypervel\PHPStan\Support\CollectionHelper;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\AutowiredService;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\BenevolentUnionType;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\IntegerType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

use function array_filter;
use function in_array;

#[AutowiredService]
class ModelAttributedClassDynamicMethodReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    /**
     * Create the extension for the model methods that build the class an attribute names.
     */
    public function __construct(
        private BuilderHelper $builderHelper,
        private CollectionHelper $collectionHelper,
    ) {
    }

    /**
     * Get the class the extension applies to.
     */
    public function getClass(): string
    {
        return Model::class;
    }

    /**
     * Determine whether the method is the model's own newCollection() or newEloquentBuilder().
     */
    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        // An override declares its own class.
        return in_array($methodReflection->getName(), ['newCollection', 'newEloquentBuilder'], true)
            && $methodReflection->getDeclaringClass()->getName() === Model::class;
    }

    /**
     * Return the collection the model's CollectedBy attribute names, or the builder UseEloquentBuilder names.
     */
    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope,
    ): ?Type {
        $modelType = $scope->getType($methodCall->var);
        $keyType = new BenevolentUnionType([new IntegerType, new StringType]);
        $types = [];

        foreach ($modelType->getObjectClassNames() as $modelName) {
            $model = TypeCombinator::intersect($modelType, new ObjectType($modelName));

            $types[] = $methodReflection->getName() === 'newCollection'
                ? $this->collectionHelper->determineCollectionClass($modelName, $model, $keyType)
                : $this->builderHelper->determineEloquentBuilderClass($modelName, $model);
        }

        $types = array_filter($types);

        return $types === [] ? null : TypeCombinator::union(...$types);
    }
}
