<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Concerns;

use Hypervel\Database\Eloquent\Attributes\Boot;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Passport\Integrations\Tenancy\Models\TenantPushedAuthorizationRequestColumns;
use Hypervel\Passport\PushedAuthorizationRequest;
use Hypervel\Tenancy\Concerns\TenantBoundCredential;
use Hypervel\Tenancy\Contracts\HasTenantAccess;

/**
 * @phpstan-require-extends PushedAuthorizationRequest
 * @phpstan-require-implements HasTenantAccess
 */
#[UseColumns(TenantPushedAuthorizationRequestColumns::class)]
trait TenantBoundPassportPushedAuthorizationRequest
{
    use TenantBoundCredential;

    /**
     * Bind pushed requests to the resolved authorization server's tenant.
     */
    #[Boot]
    public static function bootTenantBoundPassportPushedAuthorizationRequest(): void
    {
        static::creating(static::bindCredentialToCurrentTenant(...));
    }
}
