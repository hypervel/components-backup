<?php

declare(strict_types=1);

namespace Hypervel\Tests\PHPStan\Rules;

use Hypervel\PHPStan\Rules\ModelColumnsRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<ModelColumnsRule> */
class ModelColumnsRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new ModelColumnsRule;
    }

    public function testRule(): void
    {
        $this->analyse([__DIR__ . '/data/model-columns.php'], [
            [
                'The column [subject] on [ModelColumns\HiddenColumns] must be a public, non-static property without a default value. Default values belong in the model\'s $attributes property.',
                24,
            ],
            [
                'The $casts property is not supported on [ModelColumns\CastingTicket], which declares its columns. Declare each column\'s type on [ModelColumns\TicketColumns] instead.',
                31,
            ],
            [
                'The model [ModelColumns\CodedTicket] has the key [code], so [ModelColumns\TicketColumns] must declare it. Set $primaryKey to null on a model without a key.',
                39,
            ],
        ]);
    }
}
