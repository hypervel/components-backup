<?php

declare(strict_types=1);

namespace ModelPropertyDependency\Models;

/**
 * Attribute reads through a model whose columns another class declares.
 */
class TicketUsage
{
    /**
     * Read a declared column.
     */
    public function subject(Ticket $ticket): string
    {
        return $ticket->subject;
    }
}
