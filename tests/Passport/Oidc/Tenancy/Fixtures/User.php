<?php

declare(strict_types=1);

namespace Hypervel\Tests\Passport\Oidc\Tenancy\Fixtures;

use Hypervel\Passport\Oidc\Concerns\HasOidcIdentity;
use Hypervel\Passport\Oidc\Contracts\OidcAuthenticatable;
use Hypervel\Tests\Passport\Tenancy\Fixtures\User as PassportUser;

class User extends PassportUser implements OidcAuthenticatable
{
    use HasOidcIdentity;

    protected ?string $table = 'users';
}
