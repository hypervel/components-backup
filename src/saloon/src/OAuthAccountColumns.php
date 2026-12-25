<?php

declare(strict_types=1);

namespace Hypervel\Saloon;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\Encrypted;
use Hypervel\Database\Eloquent\Columns\Fillable;
use Hypervel\Database\Eloquent\Columns\Hidden;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Columns\Uuid;

class OAuthAccountColumns extends Columns
{
    #[PrimaryKey]
    #[Uuid]
    public string $id;

    public string $owner_type;

    public int|string $owner_id;

    #[Fillable]
    public string $provider;

    #[Fillable]
    public ?string $provider_account_id;

    #[Fillable]
    #[Encrypted]
    #[Hidden]
    public string $access_token;

    #[Fillable]
    #[Encrypted]
    #[Hidden]
    public ?string $refresh_token;

    #[Fillable]
    public ?CarbonImmutable $expires_at;

    public ?CarbonImmutable $refresh_at;

    /** @var null|list<string> */
    #[Fillable]
    public ?array $scopes;

    public string $credential_revision;

    public ?string $refresh_claim;

    public ?CarbonImmutable $refresh_started_at;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}
