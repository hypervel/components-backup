<?php

declare(strict_types=1);

namespace Hypervel\Passport\Oidc;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Columns\Uuid;

class ClientSessionColumns extends Columns
{
    #[PrimaryKey]
    #[Uuid]
    public string $id;

    public string $browser_id;

    public string $sid;

    public string $client_id;

    public string $audience;

    public string $guard;

    public string $provider;

    public string $user_id;

    public string $subject;

    public string $issuer;

    public CarbonImmutable $expires_at;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}
