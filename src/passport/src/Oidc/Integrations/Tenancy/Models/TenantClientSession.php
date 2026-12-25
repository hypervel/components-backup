<?php

declare(strict_types=1);

namespace Hypervel\Passport\Oidc\Integrations\Tenancy\Models;

use Hypervel\Database\Eloquent\Attributes\UseFactory;
use Hypervel\Passport\Database\Factories\ClientSessionFactory;
use Hypervel\Passport\Oidc\ClientSession;
use Hypervel\Passport\Oidc\Integrations\Tenancy\Concerns\TenantBoundOidcClientSession;
use Hypervel\Tenancy\Contracts\HasTenantAccess;

#[UseFactory(ClientSessionFactory::class)]
class TenantClientSession extends ClientSession implements HasTenantAccess
{
    use TenantBoundOidcClientSession;
}
