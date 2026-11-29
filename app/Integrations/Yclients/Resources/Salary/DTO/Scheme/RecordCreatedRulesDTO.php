<?php

namespace App\Integrations\Yclients\Resources\Salary\DTO\Scheme;

use App\Integrations\Yclients\Core\ValidateResponse;

/**
 * @property RuleItemSettingDTO[] $item_settings
 */
final class RecordCreatedRulesDTO extends ValidateResponse
{
    public function __construct(
        public readonly float $fix,
        public readonly float $value,
        public readonly int $type,
        public readonly array $item_settings,
    ) {}

    protected static function rules(): array
    {
        return [
            'fix'           => ['required', 'numeric'],
            'value'         => ['required', 'numeric'],
            'type'          => ['required', 'integer'],
            'item_settings' => ['present', 'array'],
        ];
    }

    protected static function casts(): array
    {
        return [
            'item_settings' => [RuleItemSettingDTO::class],
        ];
    }

    protected static function build(array $validated): static
    {
        return new self(
            fix: $validated['fix'],
            value: $validated['value'],
            type: $validated['type'],
            item_settings: $validated['item_settings'],
        );
    }
}
