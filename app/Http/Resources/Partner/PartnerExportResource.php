<?php

declare(strict_types=1);

namespace App\Http\Resources\Partner;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PartnerExportResource extends JsonResource
{
    public function toArray(Request $request)
    {
        return [
            'id'              => $this->id,
            'organization'    => $this->organization,
            'name'            => $this->name,
            'inn'             => $this->inn,
            'ogrnip'          => $this->ogrnip,
            'contract_number' => $this->contract_number,
            'address'         => $this->address,
            'tariff'          => $this->tariff,
            'email'           => $this->email,
            'yclients_id'     => $this->yclients_id,
            'mango_telnum'    => $this->mango_telnum,
            'disabled'        => (bool) $this->disabled,
            'start_at'        => $this->start_at?->format('Y-m-d'),
            'opened_at'       => $this->opened_at?->format('Y-m-d'),
        ];
    }
}
