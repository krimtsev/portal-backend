<?php

namespace App\Integrations\Yclients\Resources\Salary\DTO\Scheme;

use App\Integrations\Yclients\Core\ValidateResponse;

final class GuaranteeMinimumRulesDTO extends ValidateResponse
{
    public function __construct(
        public readonly float $min_salary_fix,
        public readonly int $min_salary_period_type,
    ) {}

    protected static function rules(): array
    {
        return [
            'min_salary_fix'         => ['required', 'numeric'],
            'min_salary_period_type' => ['required', 'integer'],
        ];
    }

    protected static function build(array $validated): static
    {
        return new self(
            min_salary_fix: $validated['min_salary_fix'],
            min_salary_period_type: $validated['min_salary_period_type'],
        );
    }
}
