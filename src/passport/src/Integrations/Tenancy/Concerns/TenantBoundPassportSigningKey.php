<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Concerns;

use Hypervel\Database\Eloquent\Attributes\ObservedBy;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Passport\Integrations\Tenancy\Models\TenantSigningKeyColumns;
use Hypervel\Passport\Integrations\Tenancy\Observers\PassportSigningKeyObserver;
use Hypervel\Passport\SigningKey;
use Hypervel\Tenancy\Concerns\TenantScoped;

/**
 * @phpstan-require-extends SigningKey
 */
#[UseColumns(TenantSigningKeyColumns::class)]
#[ObservedBy(PassportSigningKeyObserver::class)]
trait TenantBoundPassportSigningKey
{
    use TenantScoped;
}
