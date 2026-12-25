<?php

declare(strict_types=1);

namespace Hypervel\Ai\Integrations\Tenancy\Models;

use Hypervel\Ai\Models\ConversationMessage;
use Hypervel\Database\Eloquent\Attributes\UseColumns;

/**
 * The conversation message model when tenancy partitions conversations by tenant.
 */
#[UseColumns(TenantConversationMessageColumns::class)]
class TenantConversationMessage extends ConversationMessage
{
}
