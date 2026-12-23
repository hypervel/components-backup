<?php

namespace QueryBuilderMethods;

use Hypervel\Database\Query\Builder;
use Hypervel\Database\Query\JoinClause;
use Hypervel\Support\Facades\DB;

use function PHPStan\Testing\assertType;

/**
 * @method string whereCustom(string $value)
 */
class CustomBuilder extends Builder
{
}

function test(Builder $query, JoinClause $join, CustomBuilder $customQuery): void
{
    // Hypervel: dynamic where methods are not supported.
    assertType('*ERROR*', $query->whereName('foo'));
    assertType('*ERROR*', DB::table('users')->whereNameAndEmail('foo', 'bar'));
    assertType('*ERROR*', $join->whereName('foo'));
    // Hypervel: a method a subclass declares keeps its signature.
    assertType('string', $customQuery->whereCustom('foo'));

    assertType('*ERROR*', $query->doesNotExist());

    // Macros take precedence, on instances and statically.
    assertType('Hypervel\Database\Query\Builder', $query->queryBuilderMacro());
    assertType('Hypervel\Database\Query\JoinClause', $join->queryBuilderMacro());
    assertType('string', Builder::globalCustomDatabaseQueryMacro(b: 99));
}
