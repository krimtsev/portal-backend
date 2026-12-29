<?php

declare(strict_types=1);

namespace App\Http\Requests\Ticket;

use App\Constants\File\FileSettings;
use App\Enums\Ticket\TicketType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class TicketExternalCreateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'message' => [
                'required',
                'string',
                'max:2000',
            ],
            'department_id' => [
                'required',
                'integer',
                Rule::exists('departments', 'id')->whereNull('deleted_at'),
            ],
            'partner_id' => [
                'nullable',
                'integer',
            ],
            'attributes' => [
                'nullable',
                'array',
            ],
            'files' => [
                'nullable',
                'array',
                'max:5',
            ],
            'files.*' => FileSettings::getRules(20),
        ];
    }
}
