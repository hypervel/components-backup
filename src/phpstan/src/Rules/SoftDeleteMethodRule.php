<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Rules;

use Hypervel\Database\Eloquent\Factories\Factory;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\MorphTo;
use Hypervel\Database\Eloquent\SoftDeletes;
use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\RegisteredRule;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\StaticType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;

use function count;
use function in_array;
use function sprintf;
use function str_starts_with;

/**
 * Report a soft delete method called for a model that does not use soft deletes.
 *
 * The query methods and a factory's trashed() throw for such a model, with the message reported here.
 * A model class that is abstract, the base Model, static or $this in a class that can be extended, or the
 * model a trait's code is being analyzed for is not reported: the code may run for another model that
 * soft deletes.
 *
 * @implements Rule<CallLike>
 */
#[RegisteredRule(level: 0)]
class SoftDeleteMethodRule implements Rule
{
    /**
     * The query methods that need a model with soft deletes, in lowercase.
     */
    private const array QUERY_METHODS = [
        'withtrashed',
        'withouttrashed',
        'onlytrashed',
        'restore',
        'restoreorcreate',
        'createorrestore',
        'forcerestoreorcreate',
        'forcecreateorrestore',
    ];

    /**
     * Create a new soft delete method rule instance.
     */
    public function __construct(
        private ModelRuleHelper $modelRuleHelper,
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
     * Report the call when every model it can run for lacks soft deletes.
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

        $method = $node->name->toLowerString();
        $isQueryMethod = in_array($method, self::QUERY_METHODS, true);

        if (! $isQueryMethod && $method !== 'trashed') {
            return [];
        }

        $models = $this->calledModels($this->modelRuleHelper->callerType($node, $scope), $method, $isQueryMethod);

        if ($models === null) {
            return [];
        }

        foreach (TypeUtils::flattenTypes($models) as $modelType) {
            // Code written for static or $this may run for a subclass that soft deletes, so it checks
            // isSoftDeletable() first.
            if ($modelType instanceof StaticType && ! $modelType->getClassReflection()->isFinal()) {
                return [];
            }
        }

        // A trait's code runs for every model that uses the trait, and PHPStan analyzes it once for each.
        $traitUser = $scope->isInTrait() ? $scope->getClassReflection()?->getName() : null;
        $errors = [];

        foreach ($models->getObjectClassReflections() as $model) {
            if ($model->getName() === $traitUser) {
                return [];
            }

            // hasTraitUse() does not see a trait that a parent class uses through another trait.
            if ($model->isAbstract() || $model->getName() === Model::class || isset($model->getTraits(true)[SoftDeletes::class])) {
                return [];
            }

            $errors[] = RuleErrorBuilder::message(sprintf(
                '%s() needs a model that uses soft deletes, and [%s] does not.',
                $node->name->toString(),
                $model->getName(),
            ))->identifier('hypervel.softDeleteMethod')->build();
        }

        return $errors;
    }

    /**
     * Return the models the call runs for, or null when the receiver is not one the rule checks.
     */
    private function calledModels(Type $callerType, string $method, bool $isQueryMethod): ?Type
    {
        $models = [];

        // Each member of a union is its own receiver, with its own model.
        foreach (TypeUtils::flattenTypes($callerType) as $receiver) {
            $classes = $receiver->getObjectClassReflections();

            if (count($classes) !== 1) {
                return null;
            }

            $callerClass = $classes[0];

            // A class's own method of this name, such as a factory's own trashed() state, decides for itself.
            // Without one, a model or relation forwards the call to the query.
            if ($callerClass->hasNativeMethod($method)
                && ! str_starts_with($callerClass->getNativeMethod($method)->getDeclaringClass()->getName(), 'Hypervel\Database\Eloquent\\')) {
                return null;
            }

            $model = match (true) {
                $callerClass->is(Factory::class) => $isQueryMethod ? null : $receiver->getTemplateType(Factory::class, 'TModel'),
                // A polymorphic relation decides for each model it loads.
                ! $isQueryMethod, $callerClass->is(MorphTo::class) => null,
                default => $this->modelRuleHelper->queriedModel($callerClass, $receiver),
            };

            if ($model === null) {
                return null;
            }

            $models[] = $model;
        }

        return $models === [] ? null : TypeCombinator::union(...$models);
    }
}
