<?php

declare(strict_types=1);

namespace Hypervel\Tests\Ai\Fixtures\Models;

use Hypervel\Ai\Models\Conversation;
use Hypervel\Database\Eloquent\Attributes\UseColumns;

#[UseColumns(AccountConversationColumns::class)]
class AccountConversation extends Conversation
{
}
