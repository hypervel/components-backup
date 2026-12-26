<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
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

    public string $client_id;

    public string $provider;

    public int|string $user_id;

    /** @var null|array<string> */
    public ?array $scopes;

    /** @var ConsentPermissions */
    public array $permissions;

    public ?CarbonImmutable $remembered_until;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}
