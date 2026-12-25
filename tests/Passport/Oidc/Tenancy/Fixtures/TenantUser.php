<?php

declare(strict_types=1);

namespace Hypervel\Tests\Passport\Oidc\Tenancy\Fixtures;

use Hypervel\Passport\Oidc\Concerns\HasOidcIdentity;
use Hypervel\Passport\Oidc\Contracts\OidcAuthenticatable;
use Hypervel\Tests\Passport\Tenancy\Fixtures\TenantUser as PassportUser;

class TenantUser extends PassportUser implements OidcAuthenticatable
{
    use HasOidcIdentity;
}
