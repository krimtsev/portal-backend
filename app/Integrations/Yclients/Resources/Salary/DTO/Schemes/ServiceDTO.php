<?php

namespace App\Integrations\Yclients\Resources\Salary\DTO\Schemes;

use App\Integrations\Yclients\Core\ValidateResponse;

/**
 * DTO for service/goods price information
 *
 * @property float $value
 * @property int $mode
 */
final class ServiceDTO extends ValidateResponse
{
    public function __construct(
        public readonly float $value,
        public readonly int $mode
    ) {}

    protected static function rules(): array
    {
        return [
            'value' => ['required', 'numeric'],
            'mode'  => ['required', 'integer'],
        ];
    }

    protected static function build(array $validated): static
    {
        return new self(...$validated);
    }
}
