<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Passport\Http\RequestParameters;

/**
 * @phpstan-import-type OAuthParameters from RequestParameters
 */
class PushedAuthorizationRequestColumns extends Columns
{
    #[PrimaryKey]
    public string $id;

    public ?string $client_id;

    public ?string $registration_id;

    /** @var OAuthParameters */
    public array $parameters;

    /** @var array<int, string> */
    public array $scopes;

    public string $redirect_uri;

    public CarbonImmutable $expires_at;
}
