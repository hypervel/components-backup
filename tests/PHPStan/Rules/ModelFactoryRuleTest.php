<?php

declare(strict_types=1);

namespace Hypervel\Tests\PHPStan\Rules;

use Hypervel\PHPStan\Rules\ModelFactoryRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<ModelFactoryRule> */
class ModelFactoryRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return self::getContainer()->getByType(ModelFactoryRule::class);
    }

    public function testRule(): void
    {
        $this->analyse([__DIR__ . '/data/model-factories.php'], [
            ['The model [ModelFactories\Payment] names no factory. Add #[UseFactory] with its factory class to the model.', 46],
            ['The model [ModelFactories\Refund] names no factory. Add #[UseFactory] with its factory class to the model.', 59],
            ['The model [ModelFactories\Invoice] names no factory. Add #[UseFactory] with its factory class to the model.', 60],
            ['The model [ModelFactories\Payment] names no factory. Add #[UseFactory] with its factory class to the model.', 61],
            ['The model [Hypervel\Database\Eloquent\Model] names no factory. Add #[UseFactory] with its factory class to the model.', 63],
        ]);
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/../phpstan-tests.neon'];
    }
}
