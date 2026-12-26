<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\Fillable;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Columns\Uuid;

/**
 * @phpstan-import-type ConsentPermissions from Consent
 */
class ConsentColumns extends Columns
{
    #[PrimaryKey]
    #[Uuid]
    public string $id;

    #[Fillable]
    public string $client_id;

    #[Fillable]
    public string $provider;

    #[Fillable]
    public int|string $user_id;

    /** @var null|array<string> */
    #[Fillable]
    public ?array $scopes;

    /** @var ConsentPermissions */
    #[Fillable]
    public array $permissions;

    #[Fillable]
    public ?CarbonImmutable $remembered_until;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}
