<?php

declare(strict_types=1);

namespace Hypervel\Tenancy\Resolution;

use Hypervel\Contracts\Routing\UrlGenerator;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Http\Request;
use Hypervel\Routing\Route;
use Hypervel\Tenancy\Contracts\Tenant as TenantContract;
use Hypervel\Tenancy\Contracts\TenantResolver;
use Hypervel\Tenancy\Exceptions\MisconfigurationException;
use Hypervel\Tenancy\Models\Tenant;
use Hypervel\Tenancy\TenantRepository;

use function is_string;
use function strtolower;

class PathResolver implements TenantResolver
{
    /**
     * Create the path tenant resolver.
     */
    public function __construct(
        protected TenantRepository $repository,
        protected TenantPathParameterFormatter $formatter,
        protected UrlGenerator $urls,
    ) {
    }

    /**
     * Resolve the route's tenant path parameter to a tenant.
     *
     * The parameter's name says which tenant field its value holds.
     */
    public function resolve(Request $request): ResolverResult
    {
        $route = $request->route();
        $declared = $route instanceof Route ? $this->formatter->routeParameter($route) : null;

        if ($declared === null) {
            return ResolverResult::notApplicable();
        }

        [$parameter, $field] = $declared;
        $value = $route->parameter($parameter);

        if ($value === null) {
            return ResolverResult::notApplicable();
        }

        if (! is_string($value) || $value === '') {
            return ResolverResult::invalid();
        }

        try {
            $tenant = match ($field) {
                'id' => $value === Tenant::LANDLORD_KEY
                    ? null
                    : $this->repository->findByKey($value),
                'short_key' => $this->findByShortKey($value),
                'slug' => strtolower($value) === Tenant::LANDLORD_SLUG
                    ? null
                    : $this->repository->findBySlug($value),
                default => $this->repository->findByColumn($field, $value),
            };
        } catch (MisconfigurationException $exception) {
            throw $this->unserializablePathField(
                $field,
                $parameter,
                $exception,
            );
        }

        if (
            $tenant === null
            || $tenant->isLandlord()
            || ! $tenant->isActive()
        ) {
            return ResolverResult::invalid();
        }

        $route->forgetParameter($parameter);

        $this->urls->defaults($this->formatter->routeDefaults($tenant));

        return ResolverResult::resolved($tenant);
    }

    /**
     * Resolve a compact tenant key through the canonical primary-key path.
     */
    protected function findByShortKey(
        string $shortKey,
    ): (TenantContract&Model)|null {
        $key = Tenant::keyFromShortKey($shortKey);

        return $key === null || $key === Tenant::LANDLORD_KEY
            ? null
            : $this->repository->findByKey($key);
    }

    /**
     * Create an exception for a tenant field that cannot fill its route.
     */
    protected function unserializablePathField(
        string $field,
        string $placeholder,
        MisconfigurationException $previous,
    ): MisconfigurationException {
        return MisconfigurationException::because(
            "tenant path field [{$field}] for [{{$placeholder}}] is not URL-serializable. Use a string, integer, backed enum, or stringable attribute, or map the parameter to another field.",
            $previous,
        );
    }
}
