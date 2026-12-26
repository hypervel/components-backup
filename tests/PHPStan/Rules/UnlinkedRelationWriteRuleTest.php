<?php

declare(strict_types=1);

namespace Hypervel\Tests\PHPStan\Rules;

use Hypervel\PHPStan\Rules\UnlinkedRelationWriteRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<UnlinkedRelationWriteRule> */
class UnlinkedRelationWriteRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return self::getContainer()->getByType(UnlinkedRelationWriteRule::class);
    }

    public function testRule(): void
    {
        $this->analyse([__DIR__ . '/data/unlinked-relation-writes.php'], [
            [$this->isNotLinked('create', 'BelongsTo'), 25],
            [$this->isNotLinked('make', 'BelongsTo'), 26],
            [$this->isNotLinked('firstOrCreate', 'BelongsTo'), 27],
            [$this->emptiesTheTable('TRUNCATE', 'BelongsTo'), 28],
            [$this->isNotLinked('firstOrNew', 'BelongsToMany'), 29],
            [$this->isNotLinked('make', 'BelongsToMany'), 30],
            [$this->isNotLinked('upsert', 'BelongsToMany'), 31],
            [$this->isNotLinked('firstOrCreate', 'HasManyThrough'), 32],
            [$this->isNotLinked('updateOrCreate', 'HasManyThrough'), 33],
            [$this->isNotLinked('forceCreateOrRestore', 'HasManyThrough'), 34],
            [$this->isNotLinked('insert', 'HasMany'), 35],
            [$this->isNotLinked('insertGetId', 'HasMany'), 36],
            [$this->isNotLinked('fillAndInsert', 'HasMany'), 37],
            [$this->isNotLinked('newModelInstance', 'HasMany'), 38],
            [$this->emptiesTheTable('truncate', 'HasMany'), 39],
            [$this->isNotLinked('create', 'BelongsTo'), 78],
            [$this->isNotLinked('create', 'BelongsTo'), 81],
            [$this->isNotLinked('insert', 'Relation'), 85],
        ]);
    }

    /**
     * Get the message for a method that builds or writes a row.
     */
    private function isNotLinked(string $method, string $relation): string
    {
        return "{$method}() on [Hypervel\\Database\\Eloquent\\Relations\\{$relation}] would build or write a row that is not linked to the parent model. Call it on the related model's query() for a row without the link.";
    }

    /**
     * Get the message for truncate().
     */
    private function emptiesTheTable(string $method, string $relation): string
    {
        return "{$method}() on [Hypervel\\Database\\Eloquent\\Relations\\{$relation}] ignores the relation's constraints and empties the whole table. Call it on the related model's query(), or use delete() to remove the related rows.";
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/../phpstan-tests.neon'];
    }
}
