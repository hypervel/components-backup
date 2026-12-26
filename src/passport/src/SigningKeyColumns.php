<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\Encrypted;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Columns\Uuid;

class SigningKeyColumns extends Columns
{
    #[PrimaryKey]
    #[Uuid]
    public string $id;

    public string $public_key;

    #[Encrypted]
    public ?string $private_key;

    public CarbonImmutable $activates_at;

    public int $max_token_lifetime = 0;

    public ?CarbonImmutable $retain_until;

    public ?CarbonImmutable $retires_at;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}
