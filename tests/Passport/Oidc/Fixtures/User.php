<?php

declare(strict_types=1);

namespace Hypervel\Tests\Passport\Oidc\Fixtures;

use Hypervel\Foundation\Auth\User as Authenticatable;
use Hypervel\Passport\HasApiTokens;
use Hypervel\Passport\Oidc\Concerns\HasOidcIdentity;
use Hypervel\Passport\Oidc\Contracts\OidcAuthenticatable;

class User extends Authenticatable implements OidcAuthenticatable
{
    use HasApiTokens;
    use HasOidcIdentity;

    protected ?string $table = 'users';

    protected array $guarded = [];
}
