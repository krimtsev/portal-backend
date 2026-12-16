<?php

declare(strict_types=1);

namespace App\Enums\Partner;

enum PartnerTariff: string
{
    case Standard = 'standard';
    case Basic = 'basic';
    case Regions = 'regions';
    case Prime = 'prime';

    public static function default(): self
    {
        return self::Standard;
    }

    public function searchGroup(): array
    {
        return match ($this) {
            self::Standard,
            self::Basic => [
                self::Standard->value,
                self::Basic->value
            ],
            self::Regions,
            self::Prime => [$this->value],
        };
    }
}
