<?php

declare(strict_types=1);

namespace App\Http\Requests\Statistics;

use Illuminate\Foundation\Http\FormRequest;

final class StatisticsStaffServicesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'partner_id' => [
                'required',
                'integer',
                'min:1',
            ],
            'staff_id' => [
                'required',
                'integer',
                'min:1',
            ],
            'date' => [
                'required',
                'date_format:Y-m-d',
            ],
        ];
    }
}
