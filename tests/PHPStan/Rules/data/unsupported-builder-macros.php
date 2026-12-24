<?php

declare(strict_types=1);

namespace UnsupportedBuilderMacros;

use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Model;
use stdClass;

/**
 * @param Builder<Model> $query
 */
function test(Builder $query): void
{
    $query->macro('active', fn () => null);
    $query->mixin(new stdClass);

    Builder::macro('active', fn () => null);
    Builder::mixin(new stdClass);
}
