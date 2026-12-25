<?php

declare(strict_types=1);

namespace Hypervel\Passport\Oidc\Integrations\Tenancy\Concerns;

use Hypervel\Container\Container;
use Hypervel\Contracts\Config\Repository;
use Hypervel\Database\Eloquent\Attributes\Boot;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Passport\Oidc\ClientSession;
use Hypervel\Passport\Oidc\Integrations\Tenancy\Models\TenantClientSessionColumns;
use Hypervel\Tenancy\Concerns\TenantBoundCredential;
use Hypervel\Tenancy\Contracts\HasTenantAccess;
use Hypervel\Tenancy\Models\Tenant;

/**
 * @phpstan-require-extends ClientSession
 * @phpstan-require-implements HasTenantAccess
 */
#[UseColumns(TenantClientSessionColumns::class)]
trait TenantBoundOidcClientSession
{
    use TenantBoundCredential;

    /**
     * Bind participation to the tenant completing identity authorization.
     */
    #[Boot]
    public static function bootTenantBoundOidcClientSession(): void
    {
        static::creating(static::bindCredentialToCurrentTenant(...));
    }

    /**
     * Return the owning tenant.
     *
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        /** @var class-string<Tenant> $model */
        $model = Container::getInstance()->make(Repository::class)->string('tenancy.tenant_model');

        return $this->belongsTo($model, 'tenant_id');
    }
}
