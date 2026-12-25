<?php

declare(strict_types=1);

namespace Hypervel\Passport\Oidc\Integrations\Tenancy\Jobs;

use Hypervel\Passport\Oidc\Jobs\SendBackChannelLogout as OidcLogout;
use Hypervel\Tenancy\Contracts\TenantRequired;

class SendBackChannelLogout extends OidcLogout implements TenantRequired
{
}
