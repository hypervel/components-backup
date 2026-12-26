<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;

class TokenColumns extends Columns
{
    #[PrimaryKey]
    public string $id;

    public int|string|null $user_id;

    public ?string $provider;

    public string $client_id;

    public ?string $consent_id;

    public ?string $name;

    /** @var null|array<int, string> */
    public ?array $scopes;

    /** @var null|list<string> */
    public ?array $audience;

    public ?string $dpop_jkt;

    /** @var null|array<string, mixed> */
    public ?array $oidc;

    public bool $revoked = false;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;

    public ?CarbonImmutable $expires_at;
}
