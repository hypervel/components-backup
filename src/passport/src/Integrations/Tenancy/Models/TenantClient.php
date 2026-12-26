<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Models;

use Hypervel\Database\Eloquent\Attributes\UseFactory;
use Hypervel\Passport\Client;
use Hypervel\Passport\Database\Factories\ClientFactory;
use Hypervel\Passport\Integrations\Tenancy\Concerns\TenantBoundPassportClient;
use Hypervel\Tenancy\Contracts\HasTenantAccess;

#[UseFactory(ClientFactory::class)]
class TenantClient extends Client implements HasTenantAccess
{
    use TenantBoundPassportClient;
}
