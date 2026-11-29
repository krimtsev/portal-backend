<?php

namespace App\Integrations\Yclients\Resources\Salary\DTO\Schemes;

use App\Integrations\Yclients\Core\ValidateResponse;

/**
 * DTO for a single usage item
 *
 * @property int $schema_id
 * @property string $title
 */
final class UsageItemDTO extends ValidateResponse
{
    public function __construct(
        public readonly int $schema_id,
        public readonly string $title
    ) {}

    protected static function rules(): array
    {
        return [
            'schema_id' => ['required', 'integer'],
            'title'     => ['required', 'string'],
        ];
    }

    protected static function build(array $validated): static
    {
        return new self(...$validated);
    }
}
