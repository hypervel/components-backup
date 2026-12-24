<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Support;

use PhpParser\Node;
use PHPStan\Analyser\Error;
use PHPStan\Analyser\IgnoreErrorExtension;
use PHPStan\Analyser\Scope;

use function in_array;

/**
 * Ignore every error whose identifier is not listed.
 *
 * Most of the extension's rules are services, which run with any ruleset. tests.neon registers this
 * class so an analysis of test code reports only the checks that apply to it.
 */
class ReportOnlyIdentifiers implements IgnoreErrorExtension
{
    /**
     * Create a new identifier filter instance.
     *
     * @param list<string> $identifiers
     */
    public function __construct(
        private array $identifiers,
    ) {
    }

    /**
     * Determine whether the error's identifier is one that is not reported.
     */
    public function shouldIgnore(Error $error, Node $node, Scope $scope): bool
    {
        return ! in_array($error->getIdentifier(), $this->identifiers, true);
    }
}
