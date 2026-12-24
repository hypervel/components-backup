<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Rules;

use Hypervel\PHPStan\Reflection\ForwardedMethodReflection;
use Hypervel\PHPStan\Support\FacadeHelper;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\RegisteredRule;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ParametersAcceptor;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PhpToken;

use function array_any;
use function array_slice;
use function array_values;
use function count;
use function file;
use function implode;
use function in_array;
use function ltrim;
use function sprintf;
use function strtolower;

/**
 * Report arguments passed beyond a method's parameters when the method cannot read them.
 *
 * PHPStan treats a method that calls func_num_args() as variadic and stops checking how many arguments
 * its callers pass. A method that only counts its arguments, to tell an omitted argument from a null or
 * to reject extra ones, never reads the extras: PHP drops them, or the method throws. Eloquent uses that
 * guard on with(), load(), only() and others, where Laravel accepted names as separate arguments.
 *
 * @implements Rule<CallLike>
 */
#[RegisteredRule(level: 0)]
class ExtraArgumentsRule implements Rule
{
    /**
     * Whether each method reads the arguments beyond its parameters, by declaring class and name.
     *
     * @var array<string, bool>
     */
    private array $readsExtraArguments = [];

    /**
     * Create a new extra arguments rule instance.
     */
    public function __construct(
        private FacadeHelper $facadeHelper,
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
     * Report the call when it passes more arguments than a method it can run is able to read.
     *
     * @param CallLike $node
     * @param DependencyTracker&Scope $scope
     *
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! ($node instanceof MethodCall || $node instanceof StaticCall) || ! $node->name instanceof Identifier) {
            return [];
        }

        $arguments = $node->getArgs();

        // An unpacked or named argument does not say how many positions the call fills.
        if ($arguments === [] || array_any($arguments, static fn (Arg $argument): bool => $argument->unpack || $argument->name !== null)) {
            return [];
        }

        $errors = [];

        foreach ($this->facadeHelper->getCalledMethods($node, $node->name->toString(), $scope) as $method) {
            $variants = $method->getVariants();

            // PHPStan checks the count itself unless it takes the method for a variadic one.
            if (! array_any($variants, static fn (ParametersAcceptor $variant): bool => $variant->isVariadic())) {
                continue;
            }

            $acceptor = ParametersAcceptorSelector::selectFromArgs($scope, $arguments, $variants);
            $parameters = $acceptor->getParameters();

            if (! $acceptor->isVariadic()
                || count($arguments) <= count($parameters)
                || array_any($parameters, static fn (ParameterReflection $parameter): bool => $parameter->isVariadic())
                || $this->readsExtraArguments($method)) {
                continue;
            }

            $declaration = $method->getDeclaringClass()->getName() . '::' . $method->getName();

            $errors[$declaration] = RuleErrorBuilder::message(sprintf(
                '%s() is called with %d arguments but takes at most %d. It cannot read the others, so they are dropped or the call throws.',
                $declaration,
                count($arguments),
                count($parameters),
            ))->identifier('hypervel.extraArguments')->build();
        }

        return array_values($errors);
    }

    /**
     * Determine whether the method reads arguments beyond its parameters with func_get_args() or func_get_arg().
     *
     * A method whose source cannot be read is taken to read them.
     */
    private function readsExtraArguments(MethodReflection $method): bool
    {
        // A forwarded method names the class the call was made on, which does not declare it.
        while (($prototype = $method->getPrototype()) instanceof ForwardedMethodReflection) {
            $method = $prototype->getForwardedMethod();
        }

        $class = $method->getDeclaringClass();

        return $this->readsExtraArguments[$class->getName() . '::' . $method->getName()] ??= (function () use ($class, $method): bool {
            $native = $class->getNativeReflection();

            if (! $native->hasMethod($method->getName())) {
                return true;
            }

            $reflection = $native->getMethod($method->getName());
            $file = $reflection->getFileName();
            $start = $reflection->getStartLine();
            $end = $reflection->getEndLine();

            $lines = $file === false ? false : file($file);

            if ($lines === false || $start === false || $end === false) {
                return true;
            }

            // Tokens, not text, so a comment that mentions the functions does not count as a call.
            return array_any(
                PhpToken::tokenize('<?php ' . implode('', array_slice($lines, $start - 1, $end - $start + 1))),
                static fn (PhpToken $token): bool => $token->is([T_STRING, T_NAME_FULLY_QUALIFIED])
                    && in_array(strtolower(ltrim($token->text, '\\')), ['func_get_args', 'func_get_arg'], true),
            );
        })();
    }
}
