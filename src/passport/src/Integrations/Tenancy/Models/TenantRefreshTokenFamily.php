<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Models;

use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Passport\Integrations\Tenancy\Concerns\TenantBoundPassportGrant;
use Hypervel\Passport\RefreshTokenFamily;
use Hypervel\Tenancy\Contracts\HasTenantAccess;

#[UseColumns(TenantRefreshTokenFamilyColumns::class)]
class TenantRefreshTokenFamily extends RefreshTokenFamily implements HasTenantAccess
{
    use TenantBoundPassportGrant;
}
