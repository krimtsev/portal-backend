<?php

namespace App\Integrations\Yclients\Resources\Salary\DTO\Scheme;

use App\Integrations\Yclients\Core\ValidateResponse;

final class RetroBonusRulesDTO extends ValidateResponse
{
    public function __construct(
        public readonly float $percent,
        public readonly int $targets_type,
        public readonly bool $use_net_cost,
    ) {}

    protected static function rules(): array
    {
        return [
            'percent'      => ['required', 'numeric'],
            'targets_type' => ['required', 'integer'],
            'use_net_cost' => ['required', 'boolean'],
        ];
    }

    protected static function build(array $validated): static
    {
        return new self(
            percent: $validated['percent'],
            targets_type: $validated['targets_type'],
            use_net_cost: $validated['use_net_cost'],
        );
    }
}
