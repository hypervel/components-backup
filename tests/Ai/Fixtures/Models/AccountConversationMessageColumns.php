<?php

declare(strict_types=1);

namespace Hypervel\Tests\Ai\Fixtures\Models;

use Hypervel\Ai\Models\ConversationMessageColumns;

class AccountConversationMessageColumns extends ConversationMessageColumns
{
    public string $account_id;
}
