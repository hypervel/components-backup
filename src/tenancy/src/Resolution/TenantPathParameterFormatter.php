<?php

declare(strict_types=1);

namespace Hypervel\Tenancy\Resolution;

use BackedEnum;
use Hypervel\Contracts\Config\Repository;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Routing\Route;
use Hypervel\Tenancy\Contracts\Tenant;
use Hypervel\Tenancy\Exceptions\MisconfigurationException;
use Stringable;

use function is_int;
use function is_string;
use function preg_match;
use function preg_quote;

class TenantPathParameterFormatter
{
    /**
     * Create the tenant path parameter formatter.
     */
    public function __construct(
        protected Repository $config,
    ) {
    }

    /**
     * Get the tenant path parameter a route's URI declares and the field its value holds.
     *
     * Only the URI is read, since a placeholder in the route's domain is not a path parameter.
     *
     * @return null|array{string, string}
     *
     * @throws MisconfigurationException
     */
    public function routeParameter(Route $route): ?array
    {
        $declared = null;

        foreach ($this->config->array('tenancy.resolvers.path.parameters') as $parameter => $field) {
            if (preg_match('/\{' . preg_quote($parameter, '/') . '\??\}/', $route->uri()) !== 1) {
                continue;
            }

            if ($declared !== null) {
                throw MisconfigurationException::because(
                    "route [{$route->uri()}] declares the tenant path parameters [{{$declared[0]}}] and [{{$parameter}}]. A route identifies its tenant by one of them.",
                );
            }

            $declared = [$parameter, $field];
        }

        return $declared;
    }

    /**
     * Build the URL default for each tenant path parameter.
     *
     * @return array<string, string>
     */
    public function routeDefaults(Tenant&Model $tenant): array
    {
        $defaults = [];

        foreach ($this->config->array('tenancy.resolvers.path.parameters') as $parameter => $field) {
            $attribute = $field === 'short_key' ? $tenant->shortKey() : $tenant->getAttribute($field);

            if ($attribute !== null) {
                $defaults[$parameter] = $this->formatValue($field, $attribute);
            }
        }

        return $defaults;
    }

    /**
     * Format a tenant field for URLs and cache keys.
     */
    public function format(Tenant&Model $tenant, string $field): string
    {
        if ($field === 'short_key') {
            return $tenant->shortKey();
        }

        return $this->formatValue($field, $tenant->getAttribute($field));
    }

    /**
     * Convert a supported attribute value to its URL representation.
     */
    protected function formatValue(string $field, mixed $value): string
    {
        return match (true) {
            is_string($value), is_int($value) => (string) $value,
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof Stringable => (string) $value,
            default => throw MisconfigurationException::because(
                "tenant path field [{$field}] must resolve to a string, integer, backed enum, or stringable value. Use a URL-serializable attribute or map the parameter to another field.",
            ),
        };
    }
}
