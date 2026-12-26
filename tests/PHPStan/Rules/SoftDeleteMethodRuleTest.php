<?php

declare(strict_types=1);

namespace Hypervel\Tests\PHPStan\Rules;

use Hypervel\PHPStan\Rules\SoftDeleteMethodRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<SoftDeleteMethodRule> */
class SoftDeleteMethodRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return self::getContainer()->getByType(SoftDeleteMethodRule::class);
    }

    public function testRule(): void
    {
        $this->analyse([__DIR__ . '/data/soft-delete-methods.php'], [
            ['withTrashed() needs a model that uses soft deletes, and [App\Post] does not.', 23],
            ['withoutTrashed() needs a model that uses soft deletes, and [App\Post] does not.', 24],
            ['onlyTrashed() needs a model that uses soft deletes, and [App\Post] does not.', 25],
            ['restore() needs a model that uses soft deletes, and [App\Post] does not.', 26],
            ['restoreOrCreate() needs a model that uses soft deletes, and [App\Post] does not.', 27],
            ['createOrRestore() needs a model that uses soft deletes, and [App\Post] does not.', 28],
            ['forceCreateOrRestore() needs a model that uses soft deletes, and [App\Post] does not.', 29],
            ['withTrashed() needs a model that uses soft deletes, and [App\Post] does not.', 30],
            ['onlyTrashed() needs a model that uses soft deletes, and [App\Post] does not.', 31],
            ['restore() needs a model that uses soft deletes, and [App\Post] does not.', 32],
            ['onlyTrashed() needs a model that uses soft deletes, and [App\Post] does not.', 33],
            ['restoreOrCreate() needs a model that uses soft deletes, and [App\Post] does not.', 34],
            ['trashed() needs a model that uses soft deletes, and [App\Post] does not.', 35],
            ['restore() needs a model that uses soft deletes, and [SoftDeleteMethods\Receipt] does not.', 90],
            ['restore() needs a model that uses soft deletes, and [App\Post] does not.', 124],
        ]);
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/../phpstan-tests.neon'];
    }
}
