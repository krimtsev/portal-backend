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
            'income_total'            => $this->income_total ?? 0.00,
            'income_goods'            => $this->income_goods ?? 0.00,
            'income_services'         => $this->income_services ?? 0.00,
            'income_average'          => $this->income_average ?? 0.00,
            'income_average_services' => $this->income_average_services ?? 0.00,
            'retention_percent'       => $this->retention_percent ?? 0.00,
            'client_new'              => (int) $this->client_new,
            'client_return'           => (int) $this->client_return,
            'client_lost'             => (int) $this->client_lost,
        ];
    }
}
