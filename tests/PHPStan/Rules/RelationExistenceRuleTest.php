<?php

declare(strict_types=1);

namespace Hypervel\Tests\PHPStan\Rules;

use Hypervel\PHPStan\Rules\RelationExistenceRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<RelationExistenceRule> */
class RelationExistenceRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return self::getContainer()->getByType(RelationExistenceRule::class);
    }

    public function testRule(): void
    {
        // REMOVED: the has(), orHas(), doesntHave() and orDoesntHave() cases of the fixture - Hypervel has only
        // the whereHas() forms.
        $this->analyse([__DIR__ . '/data/relation-existence-rule.php'], [
            [
                'Relation \'foo\' is not found in App\User model.',
                5,
            ],
            [
                'Relation \'foo\' is not found in App\User model.',
                6,
            ],
            [
                'Relation \'foo\' is not found in App\User model.',
                7,
            ],
            [
                'Relation \'foo\' is not found in App\User model.',
                8,
            ],
            [
                'Relation \'foo\' is not found in App\User model.',
                9,
            ],
            [
                'Relation \'foo\' is not found in App\Group model.',
                11,
            ],
            [
                'Relation \'foo\' is not found in App\Group model.',
                12,
            ],
            [
                'Relation \'foo\' is not found in App\Group model.',
                13,
            ],
            [
                'Relation \'foo\' is not found in App\Group model.',
                14,
            ],
            [
                'Relation \'foo\' is not found in App\Group model.',
                15,
            ],
            [
                'Relation \'foo\' is not found in App\Account model.',
                17,
            ],
            [
                'Relation \'foo\' is not found in App\Account model.',
                18,
            ],
            [
                'Relation \'foo\' is not found in App\Account model.',
                19,
            ],
            [
                'Relation \'foo\' is not found in App\Account model.',
                20,
            ],
            [
                'Relation \'foo\' is not found in App\Account model.',
                21,
            ],
            [
                'Relation \'foo\' is not found in App\Transaction model.',
                23,
            ],
            [
                'Relation \'foo\' is not found in App\Transaction model.',
                24,
            ],
            [
                'Relation \'foo\' is not found in App\Transaction model.',
                25,
            ],
            [
                'Relation \'foo\' is not found in App\Transaction model.',
                26,
            ],
            [
                'Relation \'foo\' is not found in App\Transaction model.',
                27,
            ],
            [
                'Relation \'foo\' is not found in App\User model.',
                29,
            ],
            [
                'Relation \'foo\' is not found in App\User model.',
                30,
            ],
            [
                'Relation \'foo\' is not found in App\User model.',
                31,
            ],
            [
                'Relation \'foo\' is not found in App\User model.',
                32,
            ],
            [
                'Relation \'foo\' is not found in App\User model.',
                33,
            ],
            [
                'Relation \'foo\' is not found in App\Account model.',
                33,
            ],
            [
                'Relation \'foo\' is not found in App\User model.',
                34,
            ],
            [
                'Relation \'foo\' is not found in App\User model.',
                37,
            ],
            [
                'Relation \'foo\' is not found in App\User model.',
                38,
            ],
            [
                'Relation \'foo\' is not found in App\User model.',
                39,
            ],
            [
                'Relation \'foo\' is not found in App\User model.',
                40,
            ],
            [
                'Relation \'foo\' is not found in App\User model.',
                43,
            ],
            [
                'Relation \'bar\' is not found in App\User model.',
                43,
            ],
        ]);
    }

    public function testBareRelationPaths(): void
    {
        $this->analyse([__DIR__ . '/data/relation-existence-bare-relations.php'], [
            ["Relation 'missing' is not found in App\\Comment model.", 23],
            ["Relation 'labelsOfType' is not found in App\\BareRelations\\Shelf model.", 28],
            ["Relation 'labelsOfKind' is not found in App\\BareRelations\\Shelf model.", 28],
            ["Relation 'title' is not found in App\\BareRelations\\Shelf model.", 28],
            ["Relation 'getKey' is not found in App\\BareRelations\\Shelf model.", 28],
            ["Relation 'where' is not found in App\\BareRelations\\Shelf model.", 28],
        ]);
    }

    public function testLoading(): void
    {
        $this->analyse([__DIR__ . '/data/relation-existence-loading.php'], [
            ["Relation 'missing' is not found in App\\User model.", 14],
            ["Relation 'missing' is not found in App\\Account model.", 15],
            ["Relation 'missing' is not found in App\\User model.", 16],
            ["Relation 'missing' is not found in App\\Account model.", 17],
            ["Relation 'missing' is not found in App\\User model.", 18],
            ["Relation 'missing' is not found in App\\User model.", 19],
            ["Relation 'missing' is not found in App\\User model.", 20],
            ["Relation 'missing' is not found in App\\User model.", 21],
            ["Relation 'missing' is not found in App\\User model.", 22],
            ["Relation 'missing' is not found in App\\User model.", 23],
            ["Relation 'missing' is not found in App\\User model.", 24],
            ["Relation 'missing' is not found in App\\User model.", 25],
            ["Relation 'missing' is not found in App\\User model.", 26],
            ["Relation 'missing' is not found in App\\User model.", 27],
            ["Relation 'missing' is not found in App\\User model.", 28],
            ["Relation 'missing' is not found in App\\User model.", 29],
            ["Relation 'missing' is not found in App\\Account model.", 30],
            ["Relation 'missing' is not found in App\\User model.", 31],
            ["Relation 'missing' is not found in App\\User model.", 32],
            ["Relation 'missing' is not found in App\\User model.", 33],
            ["Relation 'missing' is not found in App\\User model.", 34],
            ["Relation 'accounts.transactions' is not found in App\\User model.", 35],
            ["Relation 'accounts  as  total' is not found in App\\User model.", 36],
            ["Relation 'accounts as total' is not found in App\\User model.", 37],
            ["Relation 'missing' is not found in App\\User model.", 62],
            ["Relation 'missing' is not found in App\\User model.", 63],
            ["Relation 'missing' is not found in App\\User model.", 64],
            ["Relation 'missing' is not found in App\\User model.", 65],
            ["Relation 'missing' is not found in App\\User model.", 66],
            ["Relation 'missing' is not found in App\\User model.", 67],
            ["Relation 'missing' is not found in App\\User model.", 68],
            ["Relation 'missing' is not found in App\\User model.", 69],
            ["Relation 'missing' is not found in App\\User model.", 70],
            ["Relation 'missing' is not found in App\\User model.", 71],
            ["Relation 'missing' is not found in App\\User model.", 72],
            ["Relation 'missing' is not found in App\\User model.", 73],
            ["Relation 'save' is not found in App\\User model.", 74],
            ["Relation 'missing' is not found in App\\User model.", 99],
            ["Relation 'missing' is not found in App\\Comment model.", 106],
        ]);
    }

    public function testColumnSelection(): void
    {
        $this->analyse([__DIR__ . '/data/relation-existence-column-selection.php'], [
            ["Relation 'accounts:id,user_id' is not found in App\\User model.", 18],
            ["Relation 'accounts:id,user_id' is not found in App\\User model.", 19],
            ["Relation 'transactions:id' is not found in App\\Account model.", 20],
            ["Relation 'accounts:id' is not found in App\\User model.", 21],
            ["Relation 'transactions:id' is not found in App\\Account model.", 22],
            ["Relation 'accounts:id,user_id' is not found in App\\User model.", 25],
            ["Relation 'accounts:id,user_id' is not found in App\\User model.", 26],
            ["Relation 'accounts:id,user_id' is not found in App\\User model.", 27],
            ["Relation 'accounts:id,user_id' is not found in App\\User model.", 28],
            ["Relation 'accounts:id,user_id' is not found in App\\User model.", 29],
            ["Relation 'transactions:id' is not found in App\\Account model.", 30],
            // Hypervel: withWhereHas() parses the column selection with a callback too, so lines 31 and 32 are valid.
            ["Relation 'accounts:id' is not found in App\\User model.", 33],
        ]);
    }

    public function testHypervelReceiversAndNameForms(): void
    {
        $this->analyse([__DIR__ . '/data/relation-existence-hypervel.php'], [
            ["Relation 'missing' is not found in App\\User model.", 47],
            ["Relation 'missing' is not found in App\\User model.", 48],
            ["Relation 'missing' is not found in App\\Team model.", 49],
            ["Relation 'accounts:id' is not found in App\\User model.", 62],
            ["Relation 'commentable.user' is not found in App\\Comment model.", 68],
            ["Relation 'missing' is not found in App\\Post model.", 77],
        ]);
    }

    /** @return string[] */
    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/phpstan-rules.neon',
        ];
    }
}
