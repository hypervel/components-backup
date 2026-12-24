<?php

declare(strict_types=1);

namespace Hypervel\Tests\Database\Fixtures\Models;

use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\Ulid;

class EloquentModelMarkingUlidKeyColumns extends Columns
{
    #[PrimaryKey]
    #[Ulid]
    public string $id;
}
