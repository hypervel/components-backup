<?php

declare(strict_types=1);

namespace Hypervel\Saloon\Integrations\Tenancy\Models;

use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Saloon\OAuthAccount as BaseOAuthAccount;
use Hypervel\Tenancy\Concerns\TenantScoped;

#[UseColumns(TenantOAuthAccountColumns::class)]
class OAuthAccount extends BaseOAuthAccount
{
    use TenantScoped;
}
