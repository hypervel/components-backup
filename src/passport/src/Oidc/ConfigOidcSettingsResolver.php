<?php

declare(strict_types=1);

namespace Hypervel\Passport\Oidc;

use Hypervel\Contracts\Config\Repository;
use Hypervel\Passport\Oidc\Contracts\OidcSettingsResolver;

class ConfigOidcSettingsResolver implements OidcSettingsResolver
{
    /**
     * Create the configuration-backed identity settings resolver.
     */
    public function __construct(protected Repository $config)
    {
    }

    /**
     * Resolve the configured identity settings.
     */
    public function resolve(): OidcSettings
    {
        return new OidcSettings(
            $this->config->integer('passport.oidc.id_token_lifetime'),
            $this->config->array('passport.oidc.scope_claims'),
            $this->config->nullableString('passport.oidc.pairwise_secret'),
        );
    }
}
