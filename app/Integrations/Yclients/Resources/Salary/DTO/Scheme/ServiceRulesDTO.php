<?php

namespace App\Integrations\Yclients\Resources\Salary\DTO\Scheme;

use App\Integrations\Yclients\Core\ValidateResponse;

/**
 * @property RuleItemSettingDTO[] $item_settings
 */
final class ServiceRulesDTO extends ValidateResponse
{
    public function __construct(
        public readonly float $value,
        public readonly int $type,
        public readonly bool $use_net_cost,
        public readonly array $item_settings,
    ) {}

    protected static function rules(): array
    {
        return [
            'value'         => ['required', 'numeric'],
            'type'          => ['required', 'integer'],
            'use_net_cost'  => ['required', 'boolean'],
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
            value: $validated['value'],
            type: $validated['type'],
            use_net_cost: $validated['use_net_cost'],
            item_settings: $validated['item_settings'],
        );
    }
}
