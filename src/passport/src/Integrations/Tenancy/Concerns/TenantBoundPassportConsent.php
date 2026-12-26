<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy\Concerns;

use Hypervel\Container\Container;
use Hypervel\Database\Eloquent\Attributes\Boot;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Passport\Consent;
use Hypervel\Passport\Integrations\Tenancy\Models\TenantConsentColumns;
use Hypervel\Tenancy\Concerns\TenantBoundCredential;
use Hypervel\Tenancy\Contracts\HasTenantAccess;
use Hypervel\Tenancy\TenancyManager;
use League\OAuth2\Server\Exception\OAuthServerException;

/**
 * @phpstan-require-extends Consent
 * @phpstan-require-implements HasTenantAccess
 */
#[UseColumns(TenantConsentColumns::class)]
trait TenantBoundPassportConsent
{
    use TenantBoundCredential;

    /**
     * Bind new approvals to the tenant granting consent.
     */
    #[Boot]
    public static function bootTenantBoundPassportConsent(): void
    {
        static::creating(static function (Consent $consent): void {
            static::bindCredentialToCurrentTenant($consent);

            if (! Container::getInstance()->make(TenancyManager::class)->tenantOrFail()->isActive()) {
                throw OAuthServerException::accessDenied();
            }
        });
    }
}
