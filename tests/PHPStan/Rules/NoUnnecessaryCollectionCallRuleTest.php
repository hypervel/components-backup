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
     * Tests can narrow the rule's only and except settings.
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
        // SoftDeletes adds a global scope. The rule cannot prove that these queries or
        // those reached through a relation or variable are equivalent.
        $this->analyse([__DIR__ . '/data/UnnecessaryCollectionCallsEloquent.php'], [
            ['Called \'count\' on Hypervel collection, but could have been retrieved as a query with \'count()\'.', 50],
        ]);
    }

    public function testNoFalseNegativesQuery(): void
    {
        // A DB::table() query can return columns unknown to the analyzer.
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
