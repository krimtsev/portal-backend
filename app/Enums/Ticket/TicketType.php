<?php

namespace App\Enums\Ticket;

enum TicketType: string
{
    case Administrator = 'administrator';
    case Blacklist = 'blacklist';
    case Certificate = 'certificate';
    case Design = 'design';
    case Flagman = 'flagman';
    case General = 'general';
    case Opening = 'opening';
    case Specialist = 'specialist';
    case Makeup = 'makeup';
    case Podiatrist = 'podiatrist';
    case CareerLadder = 'careerLadder';
    case Refund = 'refund';

    public static function default(): self
    {
        return self::General;
    }
}
