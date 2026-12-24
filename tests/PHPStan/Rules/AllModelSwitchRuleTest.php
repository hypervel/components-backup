<?php

declare(strict_types=1);

namespace Hypervel\Tests\PHPStan\Rules;

use Hypervel\PHPStan\Rules\AllModelSwitchRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<AllModelSwitchRule> */
class AllModelSwitchRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return self::getContainer()->getByType(AllModelSwitchRule::class);
    }

    public function testRule(): void
    {
        $this->analyse([__DIR__ . '/data/all-model-switches.php'], [
            ['withoutEvents() applies to every model, not only [AllModelSwitches\Receipt]. Call it as Model::withoutEvents().', 15],
            ['withoutBroadcasting() applies to every model, not only [AllModelSwitches\Receipt]. Call it as Model::withoutBroadcasting().', 20],
            ['withoutEvents() applies to every model, not only [AllModelSwitches\Receipt]. Call it as Model::withoutEvents().', 25],
            ['withoutEvents() applies to every model, not only [AllModelSwitches\Receipt]. Call it as Model::withoutEvents().', 30],
            ['withoutEvents() applies to every model, not only [App\User]. Call it as Model::withoutEvents().', 40],
            ['withoutBroadcasting() applies to every model, not only [App\User]. Call it as Model::withoutBroadcasting().', 41],
            ['withoutEvents() applies to every model, not only [App\User]. Call it as Model::withoutEvents().', 42],
            ['withoutEvents() applies to every model, not only [App\Post]. Call it as Model::withoutEvents().', 43],
            ['withoutEvents() applies to every model, not only [App\User]. Call it as Model::withoutEvents().', 44],
        ]);
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/../phpstan-tests.neon'];
    }
}
