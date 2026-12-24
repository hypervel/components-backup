<?php

declare(strict_types=1);

namespace Hypervel\Tests\PHPStan\Rules;

use Hypervel\PHPStan\Rules\ExtraArgumentsRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<ExtraArgumentsRule> */
class ExtraArgumentsRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return self::getContainer()->getByType(ExtraArgumentsRule::class);
    }

    public function testRule(): void
    {
        $error = static fn (string $method, int $given, int $taken, int $line): array => [
            "{$method}() is called with {$given} arguments but takes at most {$taken}. It cannot read the others, so they are dropped or the call throws.",
            $line,
        ];

        $this->analyse([__DIR__ . '/data/extra-arguments.php'], [
            $error('Hypervel\Database\Eloquent\Builder::with', 2, 1, 19),
            $error('Hypervel\Database\Eloquent\Builder::with', 2, 1, 20),
            $error('Hypervel\Database\Eloquent\Builder::withCount', 2, 1, 21),
            $error('Hypervel\Database\Eloquent\Model::with', 2, 1, 22),
            $error('Hypervel\Database\Eloquent\Model::load', 2, 1, 23),
            $error('Hypervel\Database\Eloquent\Model::only', 2, 1, 24),
            $error('Hypervel\Database\Eloquent\Model::isDirty', 2, 1, 25),
            $error('Hypervel\Database\Eloquent\Collection::loadMissing', 2, 1, 26),
            $error('Hypervel\Database\Eloquent\Factories\Factory::recycle', 2, 1, 27),
            $error('Hypervel\Database\Query\Builder::orWhere', 4, 3, 28),
            $error('ExtraArguments\CountsArguments::wasGiven', 2, 1, 50),
            $error('Hypervel\Database\Eloquent\Relations\BelongsToMany::with', 2, 1, 76),
            $error('Hypervel\Database\Eloquent\Relations\BelongsToMany::withCount', 2, 1, 77),
            $error('App\Post::withCount', 2, 1, 78),
            $error('Hypervel\Database\Eloquent\Builder::orWhere', 4, 3, 79),
        ]);
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/../phpstan-tests.neon'];
    }
}
