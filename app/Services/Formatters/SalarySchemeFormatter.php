<?php

declare(strict_types=1);

namespace App\Services\Formatters;

final class SalarySchemeFormatter
{
    /**
     * @param  array<int, array{label: string, value: string}>  $items
     */
    public function formatSchemeAdded(string $branchName, string $schemeTitle, array $items): string
    {
        return $this->build(
            icon: '🟢',
            header: __('reports.salary_scheme.added_header'),
            branchName: $branchName,
            schemeTitleLine: __('reports.salary_scheme.title', ['title' => "<b>{$schemeTitle}</b>"]),
            lines: array_map(
                fn (array $item) => "{$item['label']}: <b>{$item['value']}</b>",
                $items,
            ),
        );
    }

    /**
     * @param  array<int, array{label: string, old: string, new: string}>  $items
     */
    public function formatSchemeUpdated(string $branchName, string $oldTitle, string $newTitle, array $items): string
    {
        $schemeTitleLine = $oldTitle !== $newTitle
            ? __('reports.salary_scheme.title_changed', [
                'old' => $oldTitle,
                'new' => "<b>{$newTitle}</b>",
            ])
            : __('reports.salary_scheme.title', ['title' => "<b>{$newTitle}</b>"]);

        return $this->build(
            icon: '🟡',
            header: __('reports.salary_scheme.updated_header'),
            branchName: $branchName,
            schemeTitleLine: $schemeTitleLine,
            lines: array_map(
                fn (array $item) => "{$item['label']}: {$item['old']} ➔ <b>{$item['new']}</b>",
                $items,
            ),
        );
    }

    /**
     * @param  array<int, array{label: string, value: string}>  $items
     */
    public function formatSchemeDeleted(string $branchName, string $schemeTitle, array $items): string
    {
        return $this->build(
            icon: '🔴',
            header: __('reports.salary_scheme.deleted_header'),
            branchName: $branchName,
            schemeTitleLine: __('reports.salary_scheme.title', ['title' => $schemeTitle]),
            lines: array_map(
                fn (array $item) => "{$item['label']}: {$item['value']}",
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

        if ($lines !== []) {
            $head[] = '';
        }

        return implode("\n", array_merge($head, $lines));
    }
}
