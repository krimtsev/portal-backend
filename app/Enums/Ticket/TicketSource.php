<?php

namespace App\Enums\Ticket;

enum TicketSource: string
{
    case Portal = 'portal';
    case External = 'external';

    public static function default(): self
    {
        return self::Portal;
    }
}
