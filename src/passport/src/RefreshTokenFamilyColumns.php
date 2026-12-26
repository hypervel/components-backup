<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Columns\Uuid;

class RefreshTokenFamilyColumns extends Columns
{
    #[PrimaryKey]
    #[Uuid]
    public string $id;

    public ?string $consent_id;

    /** @var null|array<string, mixed> */
    public ?array $oidc;

    public ?CarbonImmutable $revoked_at;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}
