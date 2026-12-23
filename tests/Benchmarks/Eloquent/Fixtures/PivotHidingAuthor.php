<?php

declare(strict_types=1);

namespace Hypervel\Tests\Benchmarks\Eloquent\Fixtures;

class PivotHidingAuthor extends Author
{
    protected ?string $table = 'authors';

    protected array $hidden = ['pivot'];
}
