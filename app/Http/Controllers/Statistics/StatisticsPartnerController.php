<?php

declare(strict_types=1);

namespace App\Http\Controllers\Statistics;

use App\Constants\Cache\StatisticsCache;
use App\Helpers\Cache;
use App\Http\Controllers\Controller;
use App\Http\Requests\Statistics\StatisticsPartnerRequest;
use App\Models\Partner\Partner;
use App\Responses\JsonResponse;
use App\Services\Statistics\StatisticsPartnerService;

final class StatisticsPartnerController extends Controller
{
    public function __construct(
        private readonly StatisticsPartnerService $statisticsService
    ) {}

    /**
     * Статистика по филиалам
     */
    public function income(StatisticsPartnerRequest $request): \Illuminate\Http\JsonResponse
    {
        $partner = Partner::findOrFail($request->input('filters.partner_id'));
        $date = $request->input('filters.date');
        $monthsCount = (int) $request->input('filters.months_count', 6);

        $companyId = (int) $partner->yclients_id;

        /*        $stats = Cache::remember(
                    "statistics_partner_income_{$companyId}_{$date}_{$monthsCount}_months",
                    now()->addHours(3),
                    fn () => $this->statisticsService->getMonthlyIncomeStats(
                        $partner,
                        $date,
                        $monthsCount
                    ),
                    StatisticsCache::YC_STATISTICS_TAG
                );*/

        return JsonResponse::Send([
            'list' => $this->statisticsService->getMonthlyIncomeStats(
                $partner,
                $date,
                $monthsCount
            ),
        ]);
    }

    /**
     * Позиция филиала партнёра среди всех активных филиалов
     */
    public function rating(StatisticsPartnerRequest $request): \Illuminate\Http\JsonResponse
    {
        $partner = Partner::findOrFail($request->input('filters.partner_id'));
        $date = $request->input('filters.date');

        $companyId = (int) $partner->yclients_id;

        /*        $rating = Cache::remember(
                    "statistics_partner_rating_{$companyId}_{$date}",
                    now()->addHours(3),
                    fn () => $this->statisticsService->getPartnerRating($partner, $date),
                    StatisticsCache::YC_STATISTICS_TAG
                );*/

        return JsonResponse::Send([
            'data' => $this->statisticsService->getPartnerRating($partner, $date),
        ]);
    }

    /**
     * Ключевые показатели филиала
     */
    public function keyIndicators(StatisticsPartnerRequest $request): \Illuminate\Http\JsonResponse
    {
        $partner = Partner::findOrFail($request->input('filters.partner_id'));
        $date = $request->input('filters.date');

        $keyIndicators = $this->statisticsService->getPartnerKeyIndicators($partner, $date);
        $keyIndicators['rating'] = $this->statisticsService->getPartnerRatingForMonth($partner, $date);

        return JsonResponse::Send([
            'data' => $keyIndicators,
        ]);
    }
}
