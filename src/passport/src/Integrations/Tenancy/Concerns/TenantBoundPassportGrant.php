<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Concerns;

use Hypervel\Database\Eloquent\Attributes\ObservedBy;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Passport\Integrations\Tenancy\Observers\PassportCredentialObserver;
use Hypervel\Tenancy\Concerns\TenantBoundCredential;
use Hypervel\Tenancy\Contracts\HasTenantAccess;

/**
 * @phpstan-require-extends Model
 * @phpstan-require-implements HasTenantAccess
 */
#[ObservedBy(PassportCredentialObserver::class)]
trait TenantBoundPassportGrant
{
    use TenantBoundCredential;
}
