<?php

declare(strict_types=1);

namespace App\Enums\Partner;

enum PartnerTariff: string
{
    case Standard = 'standard';
    case Basic = 'basic';
    case Regions = 'regions';

    public static function default(): self
    {
        return self::Standard;
    }
}
