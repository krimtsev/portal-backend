<?php

declare(strict_types=1);

namespace App\Services\Statistics;

use App\Enums\Partner\PartnerTariff;
use App\Helpers\DateHelper;
use App\Helpers\MathHelper;
use App\Models\Partner\Partner;
use App\Models\User\User;
use App\Models\Yclients\YcComment;
use App\Models\Yclients\YcCompanyRetention;
use App\Models\Yclients\YcCompanyStat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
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

        $companyId = (int) $yclientsId;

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
                'value'   => (int) round($currentTotal),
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
        $companyId = (int) $partner->yclients_id;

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
                'income_average',
            ]);

        $monthlyData = [];

        foreach ($stats as $stat) {
            $monthKey = Carbon::parse($stat->start_date)->startOfMonth()->format('Y-m-d');

            $monthlyData[$monthKey] ??= [
                'income_total'    => 0.0,
                'income_goods'    => 0.0,
                'income_services' => 0.0,
                'income_average'  => 0.0,
            ];

            $monthlyData[$monthKey]['income_total'] += (float) $stat->income_total;
            $monthlyData[$monthKey]['income_goods'] += (float) $stat->income_goods;
            $monthlyData[$monthKey]['income_services'] += (float) $stat->income_services;
            $monthlyData[$monthKey]['income_average'] += (float) $stat->income_average;
        }

        $result = [];
        for ($i = 0; $i < $monthsCount; $i++) {
            $monthKey = $referenceDate->copy()->subMonths($i)->startOfMonth()->format('Y-m-d');
            $data = $monthlyData[$monthKey] ?? [
                'income_total'    => 0.0,
                'income_goods'    => 0.0,
                'income_services' => 0.0,
                'income_average'  => 0.0,
            ];

            $result[] = [
                'month'           => $monthKey,
                'income_total'    => (int) round($data['income_total']),
                'income_goods'    => (int) round($data['income_goods']),
                'income_services' => (int) round($data['income_services']),
                'income_average'  => (int) round($data['income_average']),
            ];
        }

        return $result;
    }

    /**
     * Активные партнёры с yclients_id (без дублей по yclients_id).
     * Если передан тариф — только партнёры с этим тарифом.
     *
     * @return Collection<int, Partner>
     */
    private function getActivePartnersWithIds(?PartnerTariff $tariff = null): Collection
    {
        $query = Partner::query()->withActiveYclients();

        if ($tariff !== null) {
            $query->whereIn('tariff', $tariff->searchGroup());
        }

        return $query
            ->get(['id', 'name', 'yclients_id'])
            ->filter(fn (Partner $p) => (int) $p->yclients_id > 0)
            ->unique(fn (Partner $p) => (int) $p->yclients_id)
            ->values();
    }

    /**
     * Позиция партнёра по income_total среди активных партнёров с yclients_id
     * и окно ближайших конкурентов.
     *
     * @return array{
     *     place: int|null,
     *     total: int,
     *     competitors: array<int, array{
     *         place: int,
     *         name: string,
     *         is_current: bool,
     *         income: int|null
     *     }>
     * }
     */
    public function getPartnerRating(Partner $partner, string $date): array
    {
        $companyId = (int) $partner->yclients_id;

        if (!$companyId) {
            return $this->emptyRating();
        }

        $activePartners = $this->getActivePartnersWithIds($partner->tariff);

        if ($activePartners->isEmpty()) {
            return $this->emptyRating();
        }

        $ranked = $this->rankPartnersByMonthIncome($activePartners, $date);
        $currentIndex = $ranked->search(fn (array $row) => $row['company_id'] === $companyId);

        if ($currentIndex === false) {
            return [
                'place'       => null,
                'total'       => $ranked->count(),
                'competitors' => [],
            ];
        }

        return [
            'place'       => $currentIndex + 1,
            'total'       => $ranked->count(),
            'competitors' => $this->buildCompetitorsWindow($ranked, $currentIndex),
        ];
    }

    private function emptyRating(): array
    {
        return [
            'place'       => null,
            'total'       => 0,
            'competitors' => [],
        ];
    }

    /**
     * Ранжирование партнёров по сумме income_total за ОДИН выбранный месяц.
     *
     * @return Collection<int, array{
     *     company_id: int,
     *     name: string,
     *     income: float
     * }>
     */
    private function rankPartnersByMonthIncome(
        Collection $partners,
        string $date
    ): Collection {
        $referenceDate = DateHelper::parseMonthWithoutShift($date);
        $monthStart = $referenceDate->copy()->startOfMonth()->format('Y-m-d');
        $monthEnd = $referenceDate->copy()->endOfMonth()->format('Y-m-d');

        $companyIds = $partners->map(fn (Partner $p) => (int) $p->yclients_id)->all();

        $incomes = YcCompanyStat::query()
            ->whereIn('company_id', $companyIds)
            ->monthlyForPeriod($monthStart, $monthEnd)
            ->selectRaw('company_id, SUM(income_total) as total_income')
            ->groupBy('company_id')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->company_id => (float) $row->total_income]);

        return $partners
            ->map(fn (Partner $p) => [
                'company_id' => (int) $p->yclients_id,
                'name'       => $p->name,
                'income'     => $incomes->get((int) $p->yclients_id, 0.0),
            ])
            ->sortByDesc('income')
            ->values();
    }

    /**
     * Окно из 3 ближайших позиций:
     *  - первый    → текущий + 2 следующих
     *  - последний → 2 предыдущих + текущий
     *  - в середине→ 1 до + текущий + 1 после
     *
     * Сумма отдаётся только для текущего филиала; у конкурентов income = null,
     * чтобы клиент не мог вычислить чужую выручку.
     *
     * @return array<int, array{
     *     place: int,
     *     name: string,
     *     is_current: bool,
     *     income: int|null
     * }>
     */
    private function buildCompetitorsWindow(
        Collection $ranked,
        int $currentIndex
    ): array {
        $total = $ranked->count();
        $windowSize = min(3, $total);

        if ($currentIndex === 0) {
            $windowStart = 0;
        } elseif ($currentIndex >= $total - 1) {
            $windowStart = max(0, $total - $windowSize);
        } else {
            $windowStart = $currentIndex - 1;
        }

        return $ranked
            ->slice($windowStart, $windowSize)
            ->values()
            ->map(function (array $row, int $offset) use ($windowStart, $currentIndex) {
                $absoluteIndex = $windowStart + $offset;
                $isCurrent = $absoluteIndex === $currentIndex;

                return [
                    'place'      => $absoluteIndex + 1,
                    'name'       => $row['name'],
                    'is_current' => $isCurrent,
                    'income'     => $isCurrent ? (int) round($row['income']) : null,
                ];
            })
            ->all();
    }

    /**
     * Ключевые показатели филиала vs среднее и макс по сети.
     *
     * @return array{
     *     revenue: array{current: int, average: int, max: int},
     *     average_check: array{current: int, average: int, max: int},
     *     retention: array{current: float, average: float, max: float}
     * }
     */
    public function getPartnerKeyIndicators(Partner $partner, string $date): array
    {
        $companyId = (int) $partner->yclients_id;
        $empty = [
            'revenue'       => ['current' => 0, 'average' => 0, 'max' => 0],
            'average_check' => ['current' => 0, 'average' => 0, 'max' => 0],
            'retention'     => ['current' => 0.0, 'average' => 0.0, 'max' => 0.0],
        ];

        if (!$companyId) {
            return $empty;
        }

        $activePartners = $this->getActivePartnersWithIds($partner->tariff);
        if ($activePartners->isEmpty()) {
            return $empty;
        }

        $referenceDate = DateHelper::parseMonthWithoutShift($date);
        $monthStart = $referenceDate->copy()->startOfMonth()->format('Y-m-d');
        $monthEnd = $referenceDate->copy()->endOfMonth()->format('Y-m-d');

        $companyIds = $activePartners->map(fn (Partner $p) => (int) $p->yclients_id)->all();

        // Выручка и средний чек по всем активным филиалам за выбранный месяц
        $stats = YcCompanyStat::query()
            ->whereIn('company_id', $companyIds)
            ->monthlyForPeriod($monthStart, $monthEnd)
            ->selectRaw('company_id, SUM(income_total) as total_income, SUM(income_average) as avg_check')
            ->groupBy('company_id')
            ->get()
            ->keyBy('company_id');

        $incomes = [];
        $avgChecks = [];

        foreach ($companyIds as $cid) {
            $stat = $stats->get($cid);
            $incomes[$cid] = $stat ? (float) $stat->total_income : 0.0;
            $avgChecks[$cid] = $stat ? (float) $stat->avg_check : 0.0;
        }

        // Возвращаемость (%) по всем активным филиалам за тот же месяц.
        $retentions = YcCompanyRetention::query()
            ->whereIn('company_id', $companyIds)
            ->where('period_end', $monthEnd)
            ->get(['company_id', 'retention_percent'])
            ->keyBy('company_id');

        $retentionPercents = [];
        foreach ($companyIds as $cid) {
            $row = $retentions->get($cid);
            // компании без записи за месяц считаем как 0 %
            $retentionPercents[$cid] = $row ? (float) $row->retention_percent : 0.0;
        }

        $currentIncome = $incomes[$companyId] ?? 0.0;
        $currentAvgCheck = $avgChecks[$companyId] ?? 0.0;
        $currentRetention = $retentionPercents[$companyId] ?? 0.0;

        $count = count($incomes);

        return [
            'revenue' => [
                'current' => (int) round($currentIncome),
                'average' => $count > 0 ? (int) round(array_sum($incomes) / $count) : 0,
                'max'     => !empty($incomes) ? (int) round(max($incomes)) : 0,
            ],
            'average_check' => [
                'current' => (int) round($currentAvgCheck),
                'average' => $count > 0 ? (int) round(array_sum($avgChecks) / $count) : 0,
                'max'     => !empty($avgChecks) ? (int) round(max($avgChecks)) : 0,
            ],
            'retention' => [
                'current' => round($currentRetention, 2),
                'average' => $count > 0
                    ? round(array_sum($retentionPercents) / $count, 2)
                    : 0.0,
                'max' => !empty($retentionPercents) ? round(max($retentionPercents), 2) : 0.0,
            ],
        ];
    }

    /**
     * Оценка филиала по комментариям гостей за выбранный месяц.
     * Учитываются только комментарии к салону (type = 0).
     *
     * @return array{rating: float|null, comments_count: int}
     */
    public function getPartnerRatingForMonth(Partner $partner, string $date): array
    {
        $result = [
            'company'   => [
                'rating' => null,
                'comments_count' => 0
            ],
            'employees' => [
                'rating' => null,
                'comments_count' => 0
            ],
        ];

        $companyId = (int) $partner->yclients_id;

        if (!$companyId) {
            return $result;
        }

        $referenceDate = DateHelper::parseMonthWithoutShift($date);

        $rows = YcComment::query()
            ->where('company_id', $companyId)
            ->whereIn('type', [0, 1])
            ->whereBetween('date', [
                $referenceDate->copy()->startOfMonth()->startOfDay(),
                $referenceDate->copy()->endOfMonth()->endOfDay(),
            ])
            ->selectRaw('type, AVG(rating) as avg_rating, COUNT(*) as comments_count')
            ->groupBy('type')
            ->get();

        foreach ($rows as $row) {
            $key = match ((int) $row->type) {
                0 => 'company',
                1 => 'staff',
                default => null,
            };

            if ($key === null) {
                continue;
            }

            $count = (int) ($row->comments_count ?? 0);

            $result[$key] = [
                'rating'         => $count > 0 && $row->avg_rating !== null
                    ? round((float) $row->avg_rating, 2)
                    : null,
                'comments_count' => $count,
            ];
        }

        return $result;
    }
}
