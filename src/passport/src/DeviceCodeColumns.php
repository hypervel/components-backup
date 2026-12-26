<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;

class DeviceCodeColumns extends Columns
{
    #[PrimaryKey]
    public string $id;

    public int|string|null $user_id;

    public ?string $provider;

    public string $client_id;

    public ?string $consent_id;

    public string $user_code;

    /** @var array<int, string> */
    public array $scopes;

    /** @var null|array<string, list<string>> */
    public ?array $resources;

    /** @var null|array<string, mixed> */
    public ?array $oidc;

    public bool $revoked = false;

    public ?CarbonImmutable $user_approved_at;

    public ?CarbonImmutable $last_polled_at;

    public ?CarbonImmutable $expires_at;
}
