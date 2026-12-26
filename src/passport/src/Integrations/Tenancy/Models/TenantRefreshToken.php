<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Models;

use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Passport\Integrations\Tenancy\Concerns\TenantBoundPassportGrant;
use Hypervel\Passport\RefreshToken;
use Hypervel\Tenancy\Contracts\HasTenantAccess;

#[UseColumns(TenantRefreshTokenColumns::class)]
class TenantRefreshToken extends RefreshToken implements HasTenantAccess
{
    use TenantBoundPassportGrant;
}
