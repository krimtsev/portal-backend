<?php

declare(strict_types=1);

namespace App\Http\Requests\Ticket;

use App\Constants\File\FileSettings;
use App\Helpers\MessageHelper;
use App\Helpers\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

final class TicketRefundCreateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Лишние символы в имени, телефоне и номере не отклоняем, а убираем.
     * Сумму не режем: всё, что не является числом, отклонит валидация
     */
    protected function prepareForValidation(): void
    {
        foreach (['name', 'phone', 'code', 'sum'] as $field) {
            $value = $this->input($field);

            if (!is_scalar($value)) {
                continue;
            }

            $value = (string) $value;

            $this->merge([
                $field => match ($field) {
                    'name'  => MessageHelper::personName($value),
                    'phone' => PhoneNumber::sanitize($value),
                    'code'  => MessageHelper::plainText($value),
                    'sum'   => MessageHelper::decimalNumber($value),
                },
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                'regex:/[\p{L}\p{N}]/u',
            ],
            'phone' => [
                'required',
                'string',
                'max:20',
            ],
            'code' => [
                'required',
                'string',
                'max:50',
            ],
            'sum' => [
                'required',
                'numeric',
                'decimal:0,2',
                'gt:0',
            ],
            'message' => [
                'nullable',
                'string',
                'max:2000',
            ],
            'files' => [
                'nullable',
                'array',
                'max:5',
            ],
            'files.*' => [
                'file',
                'mimes:pdf,' . FileSettings::IMAGE_WEB_MIMES,
                'max:' . (5 * 1024),
            ],
        ];
    }
}
