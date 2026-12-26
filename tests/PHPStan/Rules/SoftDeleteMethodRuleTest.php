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
            ['forceRestoreOrCreate() needs a model that uses soft deletes, and [App\Post] does not.', 30],
            ['withTrashed() needs a model that uses soft deletes, and [App\Post] does not.', 31],
            ['onlyTrashed() needs a model that uses soft deletes, and [App\Post] does not.', 32],
            ['restore() needs a model that uses soft deletes, and [App\Post] does not.', 33],
            ['onlyTrashed() needs a model that uses soft deletes, and [App\Post] does not.', 34],
            ['restoreOrCreate() needs a model that uses soft deletes, and [App\Post] does not.', 35],
            ['trashed() needs a model that uses soft deletes, and [App\Post] does not.', 36],
            ['restore() needs a model that uses soft deletes, and [SoftDeleteMethods\Receipt] does not.', 91],
            ['restore() needs a model that uses soft deletes, and [App\Post] does not.', 125],
        ]);
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/../phpstan-tests.neon'];
    }
}
