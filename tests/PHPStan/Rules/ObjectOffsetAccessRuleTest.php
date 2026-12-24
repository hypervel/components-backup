<?php

declare(strict_types=1);

namespace Hypervel\Tests\PHPStan\Rules;

use Hypervel\PHPStan\Rules\ObjectOffsetAccessRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<ObjectOffsetAccessRule> */
class ObjectOffsetAccessRuleTest extends RuleTestCase
{
    private bool $reportMaybes = false;

    protected function getRule(): Rule
    {
        return new ObjectOffsetAccessRule($this->reportMaybes);
    }

    public function testRule(): void
    {
        $model = "Cannot use App\\User as an array. It does not implement ArrayAccess, so PHP throws.\nRead a model's attribute as a property, such as \$model->name.";

        $this->analyse([__DIR__ . '/data/object-offset-access.php'], [
            [$model, 18],
            [$model, 19],
            [$model, 20],
            [$model, 21],
            ['Cannot use stdClass as an array. It does not implement ArrayAccess, so PHP throws.', 22],
            [$model, 36],
            [$model, 46],
            [$model, 47],
            [$model, 48],
            [$model, 49],
            [$model, 73],
            ['Cannot use App\User|ObjectOffsetAccess\Sealed as an array. It does not implement ArrayAccess, so PHP throws.', 74],
        ]);
    }

    public function testRuleLeavesTheReportToPhpStanWhenItReportsMaybes(): void
    {
        $this->reportMaybes = true;

        $this->analyse([__DIR__ . '/data/object-offset-access.php'], []);
    }
}
