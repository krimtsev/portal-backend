<?php

declare(strict_types=1);

namespace App\Http\Resources\Statistics;

use Illuminate\Http\Resources\Json\JsonResource;

final class StatisticsStaffServicesResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'service_id' => (int) $this->service_id,
            'title'      => (string) $this->title,
            'count'      => (int) $this->count,
            'total'      => (float) $this->total,
        ];
    }
}
