<?php

declare(strict_types=1);

namespace App\Services\Yclients;

use Carbon\Carbon;
use DB;
use Illuminate\Support\Collection;

final readonly class YcRetentionService
{
    /**
     * Считает retention компании за месяц и сохраняет в yc_company_retention.
     *
     * @param  int  $companyId  YClients ID компании (партнёра)
     * @param  string  $startDate  Первый день месяца (YYYY-MM-DD), например '2026-02-01'
     * @param  string  $endDate  Последний день месяца (YYYY-MM-DD), например '2026-02-28'
     */
    public function computeAndStore(int $companyId, string $startDate, string $endDate): void
    {
        $periodStart = Carbon::parse($startDate)->startOfMonth()->startOfDay();
        $periodEnd = Carbon::parse($endDate)->endOfMonth()->endOfDay();

        $currentWindowStart = $periodStart->copy()->subMonths(2)->startOfDay();
        $pastWindowEnd = $currentWindowStart->copy()->subDay()->endOfDay();
        $pastWindowStart = $currentWindowStart->copy()->subDays(60)->startOfDay();

        $pastBoundary = $pastWindowEnd->format('Y-m-d H:i:s');

        $rows = DB::table('yc_records')
            ->where('company_id', $companyId)
            ->where('attendance', 1)
            ->whereNotNull('client_id')
            ->where(function ($q) use ($pastWindowStart, $pastWindowEnd, $currentWindowStart, $periodEnd) {
                $q->whereBetween('datetime', [
                    $pastWindowStart->format('Y-m-d H:i:s'),
                    $pastWindowEnd->format('Y-m-d H:i:s'),
                ])->orWhereBetween('datetime', [
                    $currentWindowStart->format('Y-m-d H:i:s'),
                    $periodEnd->format('Y-m-d H:i:s'),
                ]);
            })
            ->get(['client_id', 'datetime', 'staff_id']);   // ← добавили staff_id

        // Филиал
        $past = [];
        $current = [];

        // Сотрудники филиала
        $staffPast = [];
        $staffCurrent = [];

        foreach ($rows as $row) {
            $clientId = $row->client_id;
            $isPast = $row->datetime <= $pastBoundary;

            if ($isPast) {
                $past[$clientId] = true;
            } else {
                $current[$clientId] = true;
            }

            // staff_id может быть NULL у некоторых записей
            // (например, если услуга без привязки к мастеру).
            // Такие записи учитываем в company retention,
            // но не в staff retention.
            if ($row->staff_id === null) {
                continue;
            }

            $staffId = $row->staff_id;
            if ($isPast) {
                $staffPast[$staffId][$clientId] = true;
            } else {
                $staffCurrent[$staffId][$clientId] = true;
            }
        }

        // Филиал
        $pastClients = count($past);
        $returningClients = $pastClients > 0
            ? count(array_intersect_key($current, $past))
            : 0;
        $retentionPercent = $pastClients > 0
            ? round($returningClients * 100 / $pastClients, 2)
            : 0.00;

        DB::table('yc_company_retention')->upsert(
            [[
                'company_id'        => $companyId,
                'period_start'      => $currentWindowStart->format('Y-m-d'),
                'period_end'        => $periodEnd->format('Y-m-d'),
                'past_start'        => $pastWindowStart->format('Y-m-d'),
                'past_end'          => $pastWindowEnd->format('Y-m-d'),
                'past_clients'      => $pastClients,
                'returning_clients' => $returningClients,
                'retention_percent' => $retentionPercent,
                'computed_at'       => now(),
            ]],
            [
                'company_id',
                'period_end',
            ],
            [
                'period_start',
                'past_start',
                'past_end',
                'past_clients',
                'returning_clients',
                'retention_percent',
                'computed_at',
            ],
        );

        // / Сотрудники филиала
        if (empty($staffPast) && empty($staffCurrent)) {
            return;
        }

        $staffIds = array_unique(array_merge(
            array_keys($staffPast),
            array_keys($staffCurrent),
        ));

        $staffRows = [];
        foreach ($staffIds as $staffId) {
            $sPast = $staffPast[$staffId] ?? [];
            $sCurrent = $staffCurrent[$staffId] ?? [];

            $sPastCount = count($sPast);
            $sReturning = $sPastCount > 0
                ? count(array_intersect_key($sCurrent, $sPast))
                : 0;
            $sPercent = $sPastCount > 0
                ? round($sReturning * 100 / $sPastCount, 2)
                : 0.00;

            $staffRows[] = [
                'company_id'        => $companyId,
                'staff_id'          => $staffId,
                'period_start'      => $currentWindowStart->format('Y-m-d'),
                'period_end'        => $periodEnd->format('Y-m-d'),
                'past_start'        => $pastWindowStart->format('Y-m-d'),
                'past_end'          => $pastWindowEnd->format('Y-m-d'),
                'past_clients'      => $sPastCount,
                'returning_clients' => $sReturning,
                'retention_percent' => $sPercent,
                'computed_at'       => now(),
            ];
        }

        DB::table('yc_staff_retention')->upsert(
            $staffRows,
            [
                'company_id',
                'staff_id',
                'period_end',
            ],
            [
                'period_start',
                'past_start',
                'past_end',
                'past_clients',
                'returning_clients',
                'retention_percent',
                'computed_at',
            ],
        );
    }

    /**
     * Готовые значения retention по всем филиалам за период.
     */
    public function getForPeriod(int $companyId, string $periodEnd): ?float
    {
        $value = DB::table('yc_company_retention')
            ->where('company_id', $companyId)
            ->where('period_end', $periodEnd)
            ->value('retention_percent');

        return $value !== null ? (float) $value : null;
    }

    /**
     * Готовые значения retention по всем сотрудникам компании за период.
     */
    public function getStaffForPeriod(int $companyId, string $periodEnd): Collection
    {
        return DB::table('yc_staff_retention')
            ->where('company_id', $companyId)
            ->where('period_end', $periodEnd)
            ->pluck('retention_percent', 'staff_id')
            ->map(fn ($v) => (float) $v);
    }

    /**
     * Агрегаты по всем партнёрам за период для дашборда.
     */
    public function getPartnerSummary(string $periodEnd): object
    {
        return DB::table('yc_company_retention')
            ->where('period_end', $periodEnd)
            ->selectRaw('AVG(retention_percent) as avg_retention')
            ->selectRaw('MAX(retention_percent) as max_retention')
            ->selectRaw('SUM(returning_clients) * 100.0 / NULLIF(SUM(past_clients), 0) as network_retention')
            ->first();
    }
}
