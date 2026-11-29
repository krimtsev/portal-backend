<?php

namespace App\Integrations\Yclients\Resources\Salary\DTO\Scheme;

use App\Integrations\Yclients\Core\ValidateResponse;

final class LoyaltyDiscountRulesDTO extends ValidateResponse
{
    public function __construct(
        public readonly float $value,
        public readonly int $type,
        public readonly array $tuning_settings,
    ) {}

    protected static function rules(): array
    {
        return [
            'value'           => ['required', 'numeric'],
            'type'            => ['required', 'integer'],
            'tuning_settings' => ['present', 'array'],
        ];
    }

    protected static function build(array $validated): static
    {
        return new self(
            value: $validated['value'],
            type: $validated['type'],
            tuning_settings: $validated['tuning_settings'],
        );
    }
}
