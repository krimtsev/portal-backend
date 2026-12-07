<?php

declare(strict_types=1);

namespace App\Http\Requests\Statistics;

use App\Http\Requests\BaseListRequest;

final class StatisticsPartnerRequest extends BaseListRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'filters' => [
                'required',
                'array',
            ],
            'filters.date' => [
                'required',
                'date',
            ],
            'filters.partner_id' => [
                'required',
                'integer',
            ],
            'filters.months_count' => [
                'nullable',
                'integer',
                'min:1',
                'max:12',
            ],
        ];
    }
}
