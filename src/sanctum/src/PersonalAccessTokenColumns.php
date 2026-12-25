<?php

declare(strict_types=1);

namespace Hypervel\Sanctum;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Sanctum\Concerns\TokenColumns;

class PersonalAccessTokenColumns extends Columns
{
    use TokenColumns;

    #[PrimaryKey]
    public int $id;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}
