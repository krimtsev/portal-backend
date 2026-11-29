<?php

namespace App\Integrations\Yclients\Resources\Salary\DTO\Scheme;

use App\Integrations\Yclients\Core\ValidateResponse;

final class ActivityRulesDTO extends ValidateResponse
{
    public function __construct(
        public readonly float $min_amount,
        public readonly int $min_type,
        public readonly float $perform_amount,
        public readonly int $perform_type,
        public readonly bool $every_client_enabled,
        public readonly float $every_client_min_limit_amount,
    ) {}

    protected static function rules(): array
    {
        return [
            'min_amount'                    => ['required', 'numeric'],
            'min_type'                      => ['required', 'integer'],
            'perform_amount'                => ['required', 'numeric'],
            'perform_type'                  => ['required', 'integer'],
            'every_client_enabled'          => ['required', 'boolean'],
            'every_client_min_limit_amount' => ['required', 'numeric'],
        ];
    }

    protected static function build(array $validated): static
    {
        return new self(
            min_amount: $validated['min_amount'],
            min_type: $validated['min_type'],
            perform_amount: $validated['perform_amount'],
            perform_type: $validated['perform_type'],
            every_client_enabled: $validated['every_client_enabled'],
            every_client_min_limit_amount: $validated['every_client_min_limit_amount'],
        );
    }
}
