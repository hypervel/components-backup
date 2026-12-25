<?php

declare(strict_types=1);

namespace Hypervel\Ai\Integrations\Tenancy\Models;

use Hypervel\Ai\Models\ConversationMessageColumns;

class TenantConversationMessageColumns extends ConversationMessageColumns
{
    public string $tenant_id;
}
