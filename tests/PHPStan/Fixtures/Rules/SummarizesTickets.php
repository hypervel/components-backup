<?php

declare(strict_types=1);

namespace Hypervel\Tests\PHPStan\Fixtures\Rules;

use Hypervel\Database\Eloquent\Casts\Attribute;
use Hypervel\Database\Eloquent\Columns\Fillable;

trait SummarizesTickets
{
    /**
     * @return Attribute<string, never>
     */
    #[Fillable]
    protected function summary(): Attribute
    {
        return Attribute::make(get: fn (): string => 'summary');
    }
}
