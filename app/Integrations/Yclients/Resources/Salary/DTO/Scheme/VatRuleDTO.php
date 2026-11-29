<?php

namespace App\Integrations\Yclients\Resources\Salary\DTO\Scheme;

use App\Integrations\Yclients\Core\ValidateResponse;

final class VatRuleDTO extends ValidateResponse
{
    public function __construct(
        public readonly bool $is_exclude,
        public readonly mixed $source,
        public readonly int $percent_manual_id,
    ) {}

    protected static function rules(): array
    {
        return [
            'is_exclude'        => ['required', 'boolean'],
            'source'            => ['nullable'],
            'percent_manual_id' => ['required', 'integer'],
        ];
    }

    protected static function build(array $validated): static
    {
        return new self(
            is_exclude: $validated['is_exclude'],
            source: $validated['source'] ?? null,
            percent_manual_id: $validated['percent_manual_id'],
        );
    }
}
