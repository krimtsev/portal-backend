<?php

namespace App\Integrations\Yclients\Resources\Salary\DTO\Schemes;

use App\Integrations\Yclients\Core\ValidateResponse;

/**
 * Single salary item in the list response
 *
 * @property int $id
 * @property string $title
 * @property int $weight
 * @property ServiceDTO $services
 * @property GoodsDTO $goods
 * @property SalaryDTO $salary
 * @property ?UsageCountDTO $usage_count
 */
final class SalarySchemesItemResponse extends ValidateResponse
{
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly int $weight,
        public readonly ServiceDTO $services,
        public readonly GoodsDTO $goods,
        public readonly SalaryDTO $salary,
        public readonly ?UsageCountDTO $usage_count = null,
    ) {}

    protected static function rules(): array
    {
        return [
            'id'          => ['required', 'integer'],
            'title'       => ['required', 'string'],
            'weight'      => ['required', 'integer'],
            'services'    => ['required', 'array'],
            'goods'       => ['required', 'array'],
            'salary'      => ['required', 'array'],
            'usage_count' => ['nullable', 'array'],
        ];
    }

    protected static function casts(): array
    {
        return [
            'services'    => ServiceDTO::class,
            'goods'       => GoodsDTO::class,
            'salary'      => SalaryDTO::class,
            'usage_count' => UsageCountDTO::class,
        ];
    }

    protected static function build(array $validated): static
    {
        return new self(...$validated);
    }
}
