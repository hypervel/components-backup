<?php

declare(strict_types=1);

namespace Hypervel\Passport\Oidc;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\Fillable;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Columns\Uuid;

class ClientSessionColumns extends Columns
{
    #[PrimaryKey]
    #[Uuid]
    public string $id;

    #[Fillable]
    public string $browser_id;

    #[Fillable]
    public string $sid;

    #[Fillable]
    public string $client_id;

    #[Fillable]
    public string $audience;

    #[Fillable]
    public string $guard;

    #[Fillable]
    public string $provider;

    #[Fillable]
    public string $user_id;

    #[Fillable]
    public string $subject;

    #[Fillable]
    public string $issuer;

    #[Fillable]
    public CarbonImmutable $expires_at;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}
