<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;

class AuthCodeColumns extends Columns
{
    #[PrimaryKey]
    public string $id;

    public int|string $user_id;

    public ?string $provider;

    public string $client_id;

    public ?string $consent_id;

    public ?string $access_token_id;

    public ?string $family_id;

    /** @var null|array<int, string> */
    public ?array $scopes;

    /** @var null|array<string, list<string>> */
    public ?array $resources;

    public ?string $dpop_jkt;

    /** @var null|array<string, mixed> */
    public ?array $oidc;

    public bool $revoked = false;

    public ?CarbonImmutable $expires_at;
}
