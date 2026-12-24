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
                'The column [subject] on [ModelColumns\ProtectedColumns] must be a public, non-static property without a default value. Default values belong in the model\'s $attributes property.',
                37,
            ],
            [
                'The column [subject] on [ModelColumns\ReadonlyColumns] cannot be readonly, have hooks or restrict who sets it: a columns class is only read for its declarations. Mark a column the application does not write with #[DatabaseGenerated], and compute a value in an Attribute accessor on the model.',
                42,
            ],
            [
                'The $casts property is not supported on [ModelColumns\CastingTicket], which declares its columns. Declare each column\'s type on [ModelColumns\TicketColumns] instead.',
                47,
            ],
            [
                'The $primaryKey property is not supported on [ModelColumns\CodedTicket], which declares its columns. Mark the key column with #[PrimaryKey] on [ModelColumns\TicketColumns] instead. A model without a key marks none.',
                53,
            ],
            [
                'The #[Fillable] accessor for [summary] on [ModelColumns\SummarizedTicket] has no setter, so nothing can be assigned to it.',
                65,
            ],
            [
                'The $visible property on [ModelColumns\ListedTicket] is not supported in Hypervel. List the attributes to leave out in the $hidden property, or return the model through an API resource.',
                76,
            ],
            [
                'The #[Fillable] accessor for [summary] on [ModelColumns\TraitSummarizedTicket] has no setter, so nothing can be assigned to it.',
                82,
            ],
        ]);
    }
}
