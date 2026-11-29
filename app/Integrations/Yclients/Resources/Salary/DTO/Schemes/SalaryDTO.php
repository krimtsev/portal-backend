<?php

namespace App\Integrations\Yclients\Resources\Salary\DTO\Schemes;

use App\Integrations\Yclients\Core\ValidateResponse;

/**
 * DTO for salary information
 *
 * @property float $value
 * @property string $period
 */
final class SalaryDTO extends ValidateResponse
{
    public function __construct(
        public readonly float $value,
        public readonly string $period
    ) {}

    protected static function rules(): array
    {
        return [
            'value'  => ['required', 'numeric'],
            'period' => ['required', 'string'],
        ];
    }

    protected static function build(array $validated): static
    {
        return new self(...$validated);
    }
}
