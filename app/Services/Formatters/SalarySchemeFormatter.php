<?php

declare(strict_types=1);

namespace App\Services\Formatters;

final class SalarySchemeFormatter
{
    /**
     * @param  array<int, array{label: string, value: mixed, format?: string}>  $items
     */
    public function formatSchemeAdded(string $branchName, string $schemeTitle, array $items): string
    {
        return $this->build(
            icon: '🟢',
            header: __('reports.salary_scheme.added_header'),
            branchName: $branchName,
            schemeTitleLine: __('reports.salary_scheme.title', ['title' => "<b>{$schemeTitle}</b>"]),
            lines: array_map(
                fn (array $item) => "{$item['label']}: <b>{$this->formatValue($item['value'], $item['format'] ?? null)}</b>",
                $items,
            ),
        );
    }

    /**
     * @param  array<int, array{label: string, old: mixed, new: mixed, format?: string}>  $items
     */
    public function formatSchemeUpdated(string $branchName, string $oldTitle, string $newTitle, array $items): string
    {
        $schemeTitleLine = $oldTitle !== $newTitle
            ? __('reports.salary_scheme.title_changed', [
                'old' => $oldTitle,
                'new' => "<b>{$newTitle}</b>",
            ])
            : __('reports.salary_scheme.title', ['title' => $newTitle]);

        return $this->build(
            icon: '🟡',
            header: __('reports.salary_scheme.updated_header'),
            branchName: $branchName,
            schemeTitleLine: $schemeTitleLine,
            lines: array_map(
                fn (array $item) => sprintf(
                    '%s: %s -> <b>%s</b>',
                    $item['label'],
                    $this->formatValue($item['old'], $item['format'] ?? null),
                    $this->formatValue($item['new'], $item['format'] ?? null),
                ),
                $items,
            ),
        );
    }

    /**
     * @param  array<int, array{label: string, value: mixed, format?: string}>  $items
     */
    public function formatSchemeDeleted(string $branchName, string $schemeTitle, array $items): string
    {
        return $this->build(
            icon: '🔴',
            header: __('reports.salary_scheme.deleted_header'),
            branchName: $branchName,
            schemeTitleLine: __('reports.salary_scheme.title', ['title' => $schemeTitle]),
            lines: array_map(
                fn (array $item) => "{$item['label']}: {$this->formatValue($item['value'], $item['format'] ?? null)}",
                $items,
            ),
        );
    }

    /**
     * @param  string[]  $lines
     */
    private function build(
        string $icon,
        string $header,
        string $branchName,
        string $schemeTitleLine,
        array $lines,
    ): string {
        $head = [
            "{$icon} {$header}",
            '',
            __('reports.salary_scheme.branch', ['branch' => "<b>{$branchName}</b>"]),
            $schemeTitleLine,
        ];

        return implode("\n", array_merge($head, $lines));
    }

    /**
     * Значения теперь приходят уже отформатированными ('raw').
     * 'bool' остаётся для is_use_discount.
     */
    private function formatValue(mixed $value, ?string $format): string
    {
        return match ($format) {
            'bool'  => $value ? __('reports.salary_scheme.yes') : __('reports.salary_scheme.no'),
            default => (string) $value,
        };
    }
}
