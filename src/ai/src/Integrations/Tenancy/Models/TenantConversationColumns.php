<?php

declare(strict_types=1);

namespace Hypervel\Ai\Integrations\Tenancy\Models;

use Hypervel\Ai\Models\ConversationColumns;

class TenantConversationColumns extends ConversationColumns
{
    public string $tenant_id;
}
