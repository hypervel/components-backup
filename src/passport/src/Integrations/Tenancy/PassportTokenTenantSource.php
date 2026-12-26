<?php

declare(strict_types=1);

namespace Hypervel\Passport\Integrations\Tenancy;

use Hypervel\Contracts\Auth\Factory as AuthFactory;
use Hypervel\Http\Request;
use Hypervel\Passport\Guards\TokenGuard;
use Hypervel\Tenancy\Contracts\TokenTenantSource;

use function is_string;

class PassportTokenTenantSource implements TokenTenantSource
{
    /**
     * Create the Passport token tenant source.
     */
    public function __construct(protected AuthFactory $auth)
    {
    }

    /**
     * Return the tenant key carried by the active Passport guard credential.
     */
    public function tenantKeyFromRequest(Request $request): ?string
    {
        $guard = $this->auth->guard();

        if (! $guard instanceof TokenGuard) {
            return null;
        }

        $token = $guard->token()?->token();

        // A token set with Passport::actingAs() is not stored, so it may have no owner.
        $tenantKey = $token->tenant_id ?? null;

        return is_string($tenantKey) && $tenantKey !== ''
            ? $tenantKey
            : null;
    }
}
