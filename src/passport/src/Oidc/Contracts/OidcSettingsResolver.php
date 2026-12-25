<?php

declare(strict_types=1);

namespace Hypervel\Passport\Oidc\Contracts;

use Hypervel\Passport\Oidc\OidcSettings;

interface OidcSettingsResolver
{
    /**
     * Resolve the current server's identity settings.
     */
    public function resolve(): OidcSettings;
}
