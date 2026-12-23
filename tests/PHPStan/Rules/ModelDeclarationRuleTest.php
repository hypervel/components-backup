<?php

declare(strict_types=1);

namespace Hypervel\Tests\PHPStan\Rules;

use Hypervel\PHPStan\Rules\ModelDeclarationRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<ModelDeclarationRule> */
class ModelDeclarationRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new ModelDeclarationRule;
    }

    public function testRule(): void
    {
        $this->analyse([__DIR__ . '/data/model-declarations.php'], [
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
            [
                'The $visible property on [ModelColumns\ListedTicket] is not supported in Hypervel. List the attributes to leave out in the $hidden property, or return the model through an API resource.',
                51,
            ],
        ]);
    }
}
