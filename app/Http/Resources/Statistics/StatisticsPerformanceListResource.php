<?php

declare(strict_types=1);

namespace App\Http\Resources\Statistics;

use Illuminate\Http\Resources\Json\JsonResource;

final class StatisticsPerformanceListResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                      => $this->id,
            'row_number'              => $this->row_number,
            'name'                    => $this->name,
            'disabled'                => (bool) $this->disabled,
            'company_id'              => $this->company_id,
            'income_total'            => $this->income_total,
            'income_goods'            => $this->income_goods,
            'income_services'         => $this->income_services,
            'income_average'          => $this->income_average,
            'income_average_services' => $this->income_average_services,
            'retention_percent'       => $this->retention_percent,
        ];
    }
}
