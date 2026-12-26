<?php

declare(strict_types=1);

namespace Hypervel\Tests\PHPStan\Rules;

use Hypervel\PHPStan\Methods\ModelScopeMethodResolver;
use Hypervel\PHPStan\Properties\ModelHelper;
use Hypervel\PHPStan\Properties\ModelPropertyHelper;
use Hypervel\PHPStan\Rules\ModelRuleHelper;
use Hypervel\PHPStan\Rules\NoUnnecessaryCollectionCallRule;
use Hypervel\PHPStan\Support\CollectionHelper;
use Hypervel\PHPStan\Support\RuntimeInputs;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

use function dirname;

/** @extends RuleTestCase<NoUnnecessaryCollectionCallRule> */
class NoUnnecessaryCollectionCallRuleTest extends RuleTestCase
{
    /**
     * Hypervel: the rule's only and except settings, which one test narrows.
     *
     * @var string[]
     */
    private array $onlyMethods = [];

    /** @var string[] */
    private array $excludeMethods = [];

    protected function getRule(): Rule
    {
        $container = self::getContainer();

        return new NoUnnecessaryCollectionCallRule(
            $this->createReflectionProvider(),
            $container->getByType(ModelRuleHelper::class),
            $container->getByType(ModelHelper::class),
            $container->getByType(ModelPropertyHelper::class),
            $container->getByType(ModelScopeMethodResolver::class),
            $container->getByType(CollectionHelper::class),
            $container->getByType(RuntimeInputs::class),
            $this->onlyMethods,
            $this->excludeMethods,
        );
    }

    public function testNoFalsePositives(): void
    {
        $this->analyse([__DIR__ . '/data/CorrectCollectionCalls.php'], []);
    }

    public function testNoFalseNegativesEloquent(): void
    {
        // Hypervel: App\User uses SoftDeletes, whose global scope the rule cannot show leaves the result unchanged,
        // so lines 18, 23, 29, 34, 39, 62, 72 and 92 are not reported. Line 45 calls a relation and line 57 a variable,
        // whose queries are not in view.
        // REMOVED: contains() (lines 67 and 108), where() (78), diff() (84), containsStrict() (97) and sum() (103), whose query
        // forms compare or aggregate values differently.
        $this->analyse([__DIR__ . '/data/UnnecessaryCollectionCallsEloquent.php'], [
            ['Called \'count\' on Hypervel collection, but could have been retrieved as a query with \'count()\'.', 50],
        ]);
    }

    public function testNoFalseNegativesQuery(): void
    {
        // REMOVED: max() (line 15), which aggregates values differently.
        // Hypervel: line 26 is not reported, as a DB::table() query's fetched columns are unknown.
        $this->analyse([__DIR__ . '/data/UnnecessaryCollectionCallsQuery.php'], [
            ['Called \'isNotEmpty\' on Hypervel collection, but could have been retrieved as a query with \'exists()\'.', 20],
        ]);
    }

    public function testOnlyEquivalentQueriesAreReported(): void
    {
        $this->analyse([__DIR__ . '/data/no-unnecessary-collection-call-hypervel.php'], [
            ['Called \'count\' on Hypervel collection, but could have been retrieved as a query with \'count()\'.', 141],
            ['Called \'count\' on Hypervel collection, but could have been retrieved as a query with \'count()\'.', 142],
            ['Called \'first\' on Hypervel collection, but could have been retrieved as a query with \'first()\'.', 143],
            ['Called \'first\' on Hypervel collection, but could have been retrieved as a query with \'first()\'.', 144],
            ['Called \'isEmpty\' on Hypervel collection, but could have been retrieved as a query with \'doesntExist()\'.', 145],
            ['Called \'isNotEmpty\' on Hypervel collection, but could have been retrieved as a query with \'exists()\'.', 146],
            ['Called \'take\' on Hypervel collection, but could have been retrieved as a query with \'take()->get()\'.', 147],
            ['Called \'pluck\' on Hypervel collection, but could have been retrieved as a query with \'pluck()\'.', 148],
            ['Called \'pluck\' on Hypervel collection, but could have been retrieved as a query with \'pluck()\'.', 149],
            ['Called \'pluck\' on Hypervel collection, but could have been retrieved as a query with \'pluck()\'.', 150],
            ['Called \'modelKeys\' on Hypervel collection, but could have been retrieved as a query with \'modelKeys()\'.', 151],
            ['Called \'count\' on Hypervel collection, but could have been retrieved as a query with \'count()\'.', 152],
            ['Called \'count\' on Hypervel collection, but could have been retrieved as a query with \'count()\'.', 153],
            ['Called \'first\' on Hypervel collection, but could have been retrieved as a query with \'first()\'.', 154],
            ['Called \'isEmpty\' on Hypervel collection, but could have been retrieved as a query with \'doesntExist()\'.', 155],
            ['Called \'first\' on Hypervel collection, but could have been retrieved as a query with \'first()\'.', 156],
            ['Called \'count\' on Hypervel collection, but could have been retrieved as a query with \'count()\'.', 157],
            ['Called \'isEmpty\' on Hypervel collection, but could have been retrieved as a query with \'doesntExist()\'.', 158],
            ['Called \'pluck\' on Hypervel collection, but could have been retrieved as a query with \'pluck()\'.', 159],
            ['Called \'modelKeys\' on Hypervel collection, but could have been retrieved as a query with \'modelKeys()\'.', 160],
        ]);
    }

    public function testOnlyAndExceptSettings(): void
    {
        $this->onlyMethods = ['First', 'COUNT'];
        $this->excludeMethods = ['count'];

        $this->analyse([__DIR__ . '/data/no-unnecessary-collection-call-hypervel.php'], [
            ['Called \'first\' on Hypervel collection, but could have been retrieved as a query with \'first()\'.', 143],
            ['Called \'first\' on Hypervel collection, but could have been retrieved as a query with \'first()\'.', 144],
            ['Called \'first\' on Hypervel collection, but could have been retrieved as a query with \'first()\'.', 154],
            ['Called \'first\' on Hypervel collection, but could have been retrieved as a query with \'first()\'.', 156],
        ]);
    }

    /** @return string[] */
    public static function getAdditionalConfigFiles(): array
    {
        return [dirname(__DIR__) . '/phpstan-tests.neon'];
    }
}
