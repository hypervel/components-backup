<?php

declare(strict_types=1);

namespace Hypervel\Oidc\Integrations\Tenancy\Models;

use Hypervel\Database\Eloquent\Attributes\UseFactory;
use Hypervel\Oidc\ClientSession;
use Hypervel\Oidc\Database\Factories\ClientSessionFactory;
use Hypervel\Oidc\Integrations\Tenancy\Concerns\TenantBoundOidcClientSession;
use Hypervel\Tenancy\Contracts\HasTenantAccess;

#[UseFactory(ClientSessionFactory::class)]
class TenantClientSession extends ClientSession implements HasTenantAccess
{
    use TenantBoundOidcClientSession;
}
