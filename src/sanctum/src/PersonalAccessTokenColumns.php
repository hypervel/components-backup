<?php

declare(strict_types=1);

namespace Hypervel\Sanctum;

use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\Concerns\TimestampColumns;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Sanctum\Concerns\TokenColumns;

class PersonalAccessTokenColumns extends Columns
{
    use TimestampColumns;
    use TokenColumns;

    #[PrimaryKey]
    public int $id;
}
