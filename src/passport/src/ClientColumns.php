<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\Hidden;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Columns\Uuid;

class ClientColumns extends Columns
{
    #[PrimaryKey]
    #[Uuid]
    public string $id;

    public ?string $registration_id;

    public ?string $owner_type;

    public int|string|null $owner_id;

    public bool $third_party = false;

    public string $name;

    #[Hidden]
    public ?string $secret;

    public ?string $provider;

    /** @var array<int, string> */
    public array $redirect_uris;

    /** @var array<int, string> */
    public array $grant_types;

    /** @var null|array<int, string> */
    public ?array $scopes;

    public ?string $token_endpoint_auth_method;

    public ?string $token_endpoint_auth_signing_alg;

    /** @var null|array<string, mixed> */
    public ?array $jwks;

    public ?string $jwks_uri;

    public bool $dpop_bound_access_tokens = false;

    public bool $require_pushed_authorization_requests = false;

    public string $application_type = 'web';

    public string $subject_type = 'public';

    public ?string $sector_identifier_uri;

    public string $id_token_signed_response_alg = 'RS256';

    /** @var null|list<string> */
    public ?array $post_logout_redirect_uris;

    public ?string $backchannel_logout_uri;

    public bool $backchannel_logout_session_required = false;

    public bool $require_auth_time = false;

    public ?int $default_max_age;

    /** @var null|list<string> */
    public ?array $default_acr_values;

    public bool $revoked = false;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}
