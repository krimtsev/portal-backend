<?php

declare(strict_types=1);

namespace App\Http\Resources\Statistics;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class StatisticsPartnerIncomeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'month'           => $this['month'],
            'income_total'    => $this['income_total'],
            'income_goods'    => $this['income_goods'],
            'income_services' => $this['income_services'],
        ];
    }
}
