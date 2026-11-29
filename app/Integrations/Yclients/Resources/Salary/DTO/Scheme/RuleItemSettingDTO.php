<?php

namespace App\Integrations\Yclients\Resources\Salary\DTO\Scheme;

use App\Integrations\Yclients\Core\ValidateResponse;

final class RuleItemSettingDTO extends ValidateResponse
{
    public function __construct(
        public readonly int $item_id,
        public readonly int $category_id,
        public readonly int $type,
        public readonly float $value,
    ) {}

    protected static function rules(): array
    {
        return [
            'item_id'     => ['required', 'integer'],
            'category_id' => ['required', 'integer'],
            'type'        => ['required', 'integer'],
            'value'       => ['required', 'numeric'],
        ];
    }

    protected static function build(array $validated): static
    {
        return new self(
            item_id: $validated['item_id'],
            category_id: $validated['category_id'],
            type: $validated['type'],
            value: $validated['value'],
        );
    }
}
