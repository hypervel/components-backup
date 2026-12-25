<?php

declare(strict_types=1);

namespace Hypervel\Passkeys;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\Fillable;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;

class PasskeyColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    public string $user_type;

    public int|string $user_id;

    #[Fillable]
    public string $name;

    #[Fillable]
    public string $credential_id;

    /** @var array<string, mixed> */
    #[Fillable]
    public array $credential;

    public ?CarbonImmutable $last_used_at;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}
