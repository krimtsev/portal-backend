<?php

namespace App\Integrations\Yclients\Resources\Salary\DTO\Scheme;

use App\Integrations\Yclients\Core\ValidateResponse;

final class PeriodRulesDTO extends ValidateResponse
{
    public function __construct(
        public readonly float $fix_for_period,
        public readonly string $period_name,
    ) {}

    protected static function rules(): array
    {
        return [
            'fix_for_period' => ['required', 'numeric'],
            'period_name'    => ['required', 'string'],
        ];
    }

    protected static function build(array $validated): static
    {
        return new self(
            fix_for_period: $validated['fix_for_period'],
            period_name: $validated['period_name'],
        );
    }
}
