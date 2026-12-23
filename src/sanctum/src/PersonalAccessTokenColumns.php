<?php

declare(strict_types=1);

namespace Hypervel\Sanctum;

use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\Concerns\TimestampColumns;
use Hypervel\Sanctum\Concerns\TokenColumns;

class PersonalAccessTokenColumns extends Columns
{
    use TimestampColumns;
    use TokenColumns;

    public int $id;
}
