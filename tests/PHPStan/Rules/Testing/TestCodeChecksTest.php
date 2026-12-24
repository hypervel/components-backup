<?php

declare(strict_types=1);

namespace Hypervel\Tests\PHPStan\Rules\Testing;

use Hypervel\PHPStan\Rules\Coroutine\NoRawSleepCallsRule;
use Hypervel\PHPStan\Rules\Testing\RequireExplicitDoubleModeRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\CompositeRule;
use PHPStan\Testing\RuleTestCase;

/**
 * The extension's tests.neon keeps the checks that apply to test code and drops its other rules.
 *
 * @extends RuleTestCase<CompositeRule>
 */
class TestCodeChecksTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new CompositeRule([
            self::getContainer()->getByType(NoRawSleepCallsRule::class),
            new RequireExplicitDoubleModeRule,
        ]);
    }

    public function testOnlyTheChecksForTestCodeAreReported(): void
    {
        $this->analyse([__DIR__ . '/data/test-code-checks.php'], [
            [
                'Choose strict() or passthru() before using this double.',
                14,
                'For an intentionally lenient double, use @phpstan-ignore hypervel.implicitDoubleMode (reason).',
            ],
        ]);
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/../phpstan-rules.neon', __DIR__ . '/../../../../src/phpstan/tests.neon'];
    }
}
