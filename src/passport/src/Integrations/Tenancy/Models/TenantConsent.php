<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Models;

use Hypervel\Database\Eloquent\Attributes\UseFactory;
use Hypervel\Passport\Consent;
use Hypervel\Passport\Database\Factories\ConsentFactory;
use Hypervel\Passport\Integrations\Tenancy\Concerns\TenantBoundPassportConsent;
use Hypervel\Tenancy\Contracts\HasTenantAccess;

#[UseFactory(ConsentFactory::class)]
class TenantConsent extends Consent implements HasTenantAccess
{
    use TenantBoundPassportConsent;
}
