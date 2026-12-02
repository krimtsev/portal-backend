<?php

declare(strict_types=1);

namespace App\Services\Formatters;

final class SalarySchemeFormatter
{
    /**
     * @param  array<int, array{label: string, value: string}>  $items
     */
    public function formatSchemeAdded(
        string $branchName,
        string $schemeTitle,
        array $items,
        int $companyId,
        int $salaryId,
    ): string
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
            companyId: $companyId,
            salaryId: $salaryId
        );
    }

    /**
     * @param  array<int, array{label: string, old: string, new: string}>  $items
     */
    public function formatSchemeUpdated(
        string $branchName,
        string $oldTitle,
        string $newTitle,
        array $items,
        int $companyId,
        int $salaryId,
        bool $serviceRulesChanged = false,
        bool $goodsRulesChanged = false,
    ): string {
        $schemeTitleLine = $oldTitle !== $newTitle
            ? __('reports.salary_scheme.title_changed', [
                'old' => $oldTitle,
                'new' => "<b>{$newTitle}</b>",
            ])
            : __('reports.salary_scheme.title', ['title' => "<b>{$newTitle}</b>"]);

        $lines = array_map(
            fn (array $item) => "{$item['label']}: {$item['old']} ➔ <b>{$item['new']}</b>",
            $items,
        );

        if ($serviceRulesChanged) {
            $lines[] = __('reports.salary_scheme.fields.service_rules_changed');
        }

        if ($goodsRulesChanged) {
            $lines[] = __('reports.salary_scheme.fields.goods_rules_changed');
        }

        return $this->build(
            icon: '🟡',
            header: __('reports.salary_scheme.updated_header'),
            branchName: $branchName,
            schemeTitleLine: $schemeTitleLine,
            lines: $lines,
            companyId: $companyId,
            salaryId: $salaryId,
        );
    }

    /**
     * @param  array<int, array{label: string, value: string}>  $items
     */
    public function formatSchemeDeleted(
        string $branchName,
        string $schemeTitle,
        array $items,
        int $companyId,
    ): string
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
            companyId: $companyId,
        );
    }

    public function formatNoActiveSchemes(string $branchName, int $companyId): string
    {
        return implode("\n", [
            __('reports.salary_scheme.no_active_schemes', [
                'branch' => "<b>{$branchName}</b>",
            ]),
            '',
            __('reports.salary_scheme.link', [
                'url' => $this->resolveSchemeUrl($companyId),
            ]),
        ]);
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
        int $companyId,
        ?int $salaryId = null,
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

        $tail = [
            '',
            __('reports.salary_scheme.link', [
                'url' => $this->resolveSchemeUrl($companyId, $salaryId),
            ]),
        ];

        return implode("\n", array_merge($head, $lines, $tail));
    }

    private function resolveSchemeUrl(
        int $companyId,
        ?int $salaryId = null
    ): string
    {
        $base = rtrim((string) config('yclients.url'), '/');

        if ($salaryId !== null) {
            return "{$base}/salary_params/edit/{$companyId}/{$salaryId}";
        }

        return "{$base}/salary_params/list/{$companyId}";
    }
}
