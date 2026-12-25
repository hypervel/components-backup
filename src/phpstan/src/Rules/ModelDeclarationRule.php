<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Rules;

use Error;
use Hypervel\Database\Eloquent\Attributes\Appended;
use Hypervel\Database\Eloquent\Casts\Attribute;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\ColumnMap;
use Hypervel\Database\Eloquent\Columns\Fillable;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Support\Str;
use LogicException;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\RegisteredRule;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\NeverType;
use PHPStan\Type\Type;

use function class_exists;
use function lcfirst;
use function sprintf;

/**
 * Report a model or columns class that Eloquent rejects when the model is first used.
 *
 * The declarations are checked by Eloquent's own code, so the message is the one the model would throw.
 *
 * @implements Rule<InClassNode>
 */
#[RegisteredRule(level: 0)]
class ModelDeclarationRule implements Rule
{
    /**
     * Get the node type the rule checks.
     */
    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * Report why Eloquent rejects the class's declarations.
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

            $isColumnsClass ? ColumnMap::fromClass($class) : $class::ensureValidDeclaration();

            return $isColumnsClass || ! $class::declaresColumns() ? [] : $this->unusableMarkedAccessors($classReflection, $scope->getFile());
        } catch (LogicException $exception) {
            return [
                RuleErrorBuilder::message($exception->getMessage())
                    ->identifier('hypervel.modelDeclaration')
                    ->build(),
            ];
        } catch (Error) {
            return [];
        }
    }

    /**
     * Report each marked accessor whose declared type says it lacks what its marker needs.
     *
     * A #[Fillable] accessor needs a setter and an #[Appended] one a getter. The model finds this out
     * when the name is first used, since only calling the accessor shows what it has. Here the declared
     * Attribute type answers without running it. An accessor that does not declare its Attribute's
     * types is not reported.
     *
     * @return list<IdentifierRuleError>
     */
    private function unusableMarkedAccessors(ClassReflection $classReflection, string $file): array
    {
        $errors = [];

        foreach ($classReflection->getNativeReflection()->getMethods() as $method) {
            // The base model's own methods carry no marker, and they are most of the list.
            if ($method->class === Model::class) {
                continue;
            }

            $messages = [];

            if ($method->getAttributes(Fillable::class) !== [] && $this->accessorType($classReflection, $method->getName(), 'TSet') instanceof NeverType) {
                $messages[] = sprintf(
                    'The #[Fillable] accessor for [%s] on [%s] has no setter, so nothing can be assigned to it.',
                    lcfirst(Str::snake($method->getName())),
                    $classReflection->getName(),
                );
            }

            if ($method->getAttributes(Appended::class) !== [] && $this->accessorType($classReflection, $method->getName(), 'TGet') instanceof NeverType) {
                $messages[] = sprintf(
                    'The #[Appended] method [%s::%s()] returns an Attribute without a getter, so there is nothing to add to the array form.',
                    $classReflection->getName(),
                    $method->getName(),
                );
            }

            foreach ($messages as $message) {
                $error = RuleErrorBuilder::message($message)->identifier('hypervel.modelDeclaration');

                // An accessor from a trait or a parent in another file is reported on the class, as the other declarations are.
                if ($method->getFileName() === $file && ($line = $method->getStartLine()) !== false) {
                    $error->line($line);
                }

                $errors[] = $error->build();
            }
        }

        return $errors;
    }

    /**
     * Get the get or set type an accessor method declares for its Attribute.
     */
    private function accessorType(ClassReflection $classReflection, string $method, string $template): Type
    {
        return $classReflection->getNativeMethod($method)->getVariants()[0]->getReturnType()->getTemplateType(Attribute::class, $template);
    }
}
