<?php

namespace App\Integrations\Yclients\Resources\Salary\DTO\Scheme;

use App\Integrations\Yclients\Core\ValidateResponse;

final class LoyaltySettingsDTO extends ValidateResponse
{
    public function __construct(
        public readonly bool $use_loyalty_discount,
        public readonly bool $use_loyalty_bonus,
        public readonly bool $use_loyalty_certificate,
        public readonly bool $use_loyalty_abonement,
    ) {}

    protected static function rules(): array
    {
        return [
            'use_loyalty_discount'    => ['required', 'boolean'],
            'use_loyalty_bonus'       => ['required', 'boolean'],
            'use_loyalty_certificate' => ['required', 'boolean'],
            'use_loyalty_abonement'   => ['required', 'boolean'],
        ];
    }

    protected static function build(array $validated): static
    {
        return new self(
            use_loyalty_discount: $validated['use_loyalty_discount'],
            use_loyalty_bonus: $validated['use_loyalty_bonus'],
            use_loyalty_certificate: $validated['use_loyalty_certificate'],
            use_loyalty_abonement: $validated['use_loyalty_abonement'],
        );
    }
}
