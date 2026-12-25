<?php

declare(strict_types=1);

namespace Hypervel\Tests\Ai\Fixtures\Models;

use Hypervel\Ai\Models\ConversationMessage;
use Hypervel\Database\Eloquent\Attributes\UseColumns;

#[UseColumns(AccountConversationMessageColumns::class)]
class AccountConversationMessage extends ConversationMessage
{
}
