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
                'The column [subject] on [ModelColumns\ProtectedColumns] must be a public, non-static property.',
                38,
            ],
            [
                'The column [subject] on [ModelColumns\ReadonlyColumns] cannot be readonly, have hooks or restrict who sets it: a columns class is only read for its declarations. Mark a column the application does not write with #[DatabaseGenerated], and compute a value in an Attribute accessor on the model.',
                43,
            ],
            [
                'The $casts property is not supported on [ModelColumns\CastingTicket], which declares its columns. Declare each column\'s type on [ModelColumns\TicketColumns] instead.',
                48,
            ],
            [
                'The $primaryKey property is not supported on [ModelColumns\CodedTicket], which declares its columns. Mark the key column with #[PrimaryKey] on [ModelColumns\TicketColumns] instead. A model without a key marks none.',
                54,
            ],
            [
                'The #[Fillable] accessor for [summary] on [ModelColumns\SummarizedTicket] has no setter, so nothing can be assigned to it.',
                66,
            ],
            [
                'The $visible property on [ModelColumns\ListedTicket] is not supported in Hypervel. List the attributes to leave out in the $hidden property, or return the model through an API resource.',
                77,
            ],
            [
                'The #[Fillable] accessor for [summary] on [ModelColumns\TraitSummarizedTicket] has no setter, so nothing can be assigned to it.',
                83,
            ],
            [
                'The #[Appended] method [ModelColumns\LabeledTicket::label()] returns an Attribute without a getter, so there is nothing to add to the array form.',
                95,
            ],
            [
                'The #[Appended] method [ModelColumns\UndeclaredLabeledTicket::label()] is only read on a model that declares its columns. Add #[UseColumns] to the model.',
                103,
            ],
        ]);
    }
}
