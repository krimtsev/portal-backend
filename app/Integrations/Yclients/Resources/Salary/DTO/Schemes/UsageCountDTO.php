<?php

namespace App\Integrations\Yclients\Resources\Salary\DTO\Schemes;

use App\Integrations\Yclients\Core\ValidateResponse;

/**
 * DTO for usage count information
 *
 * @property int $count
 * @property UsageItemDTO[] $usage_items
 */
final class UsageCountDTO extends ValidateResponse
{
    public function __construct(
        public readonly int $count,
        public readonly array $usage_items
    ) {}

    protected static function rules(): array
    {
        return [
            'count'       => ['required', 'integer'],
            'usage_items' => ['required', 'array'],
        ];
    }

    protected static function casts(): array
    {
        return [
            'usage_items' => [UsageItemDTO::class],
        ];
    }

    protected static function build(array $validated): static
    {
        return new self(...$validated);
    }
}
