<?php

declare(strict_types=1);

namespace App\Services\Statistics;

use App\Helpers\DateHelper;
use App\Helpers\MathHelper;
use App\Models\Partner\Partner;
use App\Models\User\User;
use App\Models\Yclients\YcCompanyStat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

final class StatisticsPartnerService
{
    /**
     * Статистика по партнеру за последние 4 месяца
     * используется на главной странице портала
     */
    public function getPartnerFinanceService(User $user): array
    {
        $user->loadMissing('partner');
        $yclientsId = $user->partner?->yclients_id;

        if (!$yclientsId) {
            return [];
        }

        $companyId = (int)$yclientsId;

        return Cache::remember(
            "company_finances_{$companyId}_last_4_months",
            now()->addHours(2),
            function () use ($companyId) {
                $referenceDate = now()->day === 1 ? now()->subDays(2) : now();
                $dateString = $referenceDate->subMonth()->format('Y-m-01');

                return $this->calculateStats($companyId, $dateString, 4);
            }
        );
    }

    private function calculateStats(int $companyId, string $date, int $monthsCount): array
    {
        $referenceDate = DateHelper::parseMonthWithoutShift($date);

        $endDate = $referenceDate->copy()->endOfMonth()->format('Y-m-d');
        $startDate = $referenceDate->copy()->subMonths($monthsCount)->startOfMonth()->format('Y-m-d');

        $stats = YcCompanyStat::forCompany($companyId)
            ->monthlyForPeriod($startDate, $endDate)
            ->get(['start_date', 'income_total']);

        $monthlyTotals = [];
        foreach ($stats as $stat) {
            $monthKey = Carbon::parse($stat->start_date)->startOfMonth()->format('Y-m-d');
            $monthlyTotals[$monthKey] = ($monthlyTotals[$monthKey] ?? 0.0) + $stat->income_total;
        }

        $result = [];

        for ($i = 0; $i < $monthsCount; $i++) {
            $currentMonth = $referenceDate->copy()->subMonths($i)->startOfMonth()->format('Y-m-d');
            $previousMonth = $referenceDate->copy()->subMonths($i + 1)->startOfMonth()->format('Y-m-d');

            $currentTotal = $monthlyTotals[$currentMonth] ?? 0.0;
            $previousTotal = $monthlyTotals[$previousMonth] ?? 0.0;

            $result[$currentMonth] = [
                'value' => (int)round($currentTotal),
                'percent' => MathHelper::calculatePercent($currentTotal, $previousTotal),
            ];
        }

        return $result;
    }

    /**
     * Детализированная статистика доходов (всего / товары / услуги)
     * за указанный месяц и N предыдущих (по умолчанию 6 месяцев).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getMonthlyIncomeStats(Partner $partner, string $date, int $monthsCount = 6): array
    {
        $companyId = (int)$partner->yclients_id;

        if (!$companyId) {
            return [];
        }

        $referenceDate = DateHelper::parseMonthWithoutShift($date);

        $endDate = $referenceDate->copy()->endOfMonth()->format('Y-m-d');
        $startDate = $referenceDate->copy()
            ->subMonths($monthsCount - 1)
            ->startOfMonth()
            ->format('Y-m-d');

        $stats = YcCompanyStat::forCompany($companyId)
            ->monthlyForPeriod($startDate, $endDate)
            ->get([
                'start_date',
                'income_total',
                'income_goods',
                'income_services',
            ]);

        $monthlyData = [];

        foreach ($stats as $stat) {
            $monthKey = Carbon::parse($stat->start_date)->startOfMonth()->format('Y-m-d');

            $monthlyData[$monthKey] ??= [
                'income_total' => 0.0,
                'income_goods' => 0.0,
                'income_services' => 0.0,
            ];

            $monthlyData[$monthKey]['income_total'] += (float)$stat->income_total;
            $monthlyData[$monthKey]['income_goods'] += (float)$stat->income_goods;
            $monthlyData[$monthKey]['income_services'] += (float)$stat->income_services;
        }

        $result = [];
        for ($i = 0; $i < $monthsCount; $i++) {
            $monthKey = $referenceDate->copy()->subMonths($i)->startOfMonth()->format('Y-m-d');
            $data = $monthlyData[$monthKey] ?? [
                'income_total' => 0.0,
                'income_goods' => 0.0,
                'income_services' => 0.0,
            ];

            $result[] = [
                'month' => $monthKey,
                'income_total' => (int)round($data['income_total']),
                'income_goods' => (int)round($data['income_goods']),
                'income_services' => (int)round($data['income_services']),
            ];
        }

        return $result;
    }

    /**
     * Позиция партнёра по income_total среди активных партнёров с yclients_id.
     *
     * @return array{place: int|null, total: int}
     */
    public function getPartnerRating(Partner $partner, string $date): array
    {
        $companyId = (int)$partner->yclients_id;

        if (!$companyId) {
            return [
                'place' => null,
                'total' => 0
            ];
        }

        $referenceDate = DateHelper::parseMonthWithoutShift($date);
        $startDate = $referenceDate->copy()->startOfMonth()->format('Y-m-d');
        $endDate = $referenceDate->copy()->endOfMonth()->format('Y-m-d');

        $activeCompanyIds = Partner::query()
            ->withActiveYclients()
            ->pluck('yclients_id')
            ->filter()
            ->map(fn($id) => (int)$id)
            ->unique()
            ->values()
            ->toArray();

        $totalPartners = count($activeCompanyIds);

        if ($totalPartners === 0) {
            return [
                'place' => null,
                'total' => 0
            ];
        }

        // Если выбранный партнёр не входит в активный пул — не ранжируем
        if (!in_array($companyId, $activeCompanyIds, true)) {
            return [
                'place' => null,
                'total' => $totalPartners
            ];
        }

        // Суммарный доход каждой компании за выбранный месяц
        $incomes = YcCompanyStat::query()
            ->whereIn('company_id', $activeCompanyIds)
            ->monthlyForPeriod($startDate, $endDate)
            ->selectRaw('company_id, SUM(income_total) as total_income')
            ->groupBy('company_id')
            ->get()
            ->mapWithKeys(fn($row) => [(int)$row->company_id => (float)$row->total_income]);

        $selectedIncome = $incomes->get($companyId, 0.0);

        // N — позиция: 1 + количество партнёров с большим доходом
        $higherCount = $incomes->filter(
            fn($income) => $income > $selectedIncome
        )->count();

        return [
            'place' => $higherCount + 1,
            'total' => $totalPartners,
        ];

    }
}
