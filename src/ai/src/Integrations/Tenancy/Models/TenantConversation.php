<?php

declare(strict_types=1);

namespace Hypervel\Ai\Integrations\Tenancy\Models;

use Hypervel\Ai\Models\Conversation;
use Hypervel\Database\Eloquent\Attributes\UseColumns;

/**
 * The conversation model when tenancy partitions conversations by tenant.
 */
#[UseColumns(TenantConversationColumns::class)]
class TenantConversation extends Conversation
{
}
