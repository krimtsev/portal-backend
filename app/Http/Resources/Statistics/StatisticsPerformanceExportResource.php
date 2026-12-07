<?php

declare(strict_types=1);

namespace App\Http\Resources\Statistics;

use Illuminate\Http\Resources\Json\JsonResource;

final class StatisticsPerformanceExportResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                      => $this->id,
            'name'                    => $this->name,
            'disabled'                => (bool) $this->disabled,
            'company_id'              => $this->company_id,
            'income_total'            => $this->income_total,
            'income_goods'            => $this->income_goods,
            'income_services'         => $this->income_services,
            'income_average'          => $this->income_average,
            'income_average_services' => $this->income_average_services,
            'fullness_percent'        => $this->fullness_percent,
        ];
    }
}
