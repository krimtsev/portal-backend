<?php

declare(strict_types=1);

namespace App\Http\Controllers\Statistics;

use App\Helpers\Pagination\Pagination;
use App\Http\Controllers\Controller;
use App\Http\Resources\Statistics\StatisticsPerformanceExportResource;
use App\Http\Resources\Statistics\StatisticsPerformanceListResource;
use App\Models\Partner\Partner;
use App\Responses\JsonResponse;
use Illuminate\Http\Request;

final class StatisticsPartnerPerformanceController extends Controller
{
    public function list(Request $request): \Illuminate\Http\JsonResponse
    {
        $date = $request->input('filters.date');

        $query = Partner::query()
            ->leftJoin('yc_company_stats', function ($join) use ($date) {
                $join->on('partners.yclients_id', '=', 'yc_company_stats.company_id')
                    ->where('yc_company_stats.start_date', '=', $date);
            })
            ->select([
                'partners.id',
                'partners.name',
                'partners.disabled',
                'partners.yclients_id as company_id',

                'yc_company_stats.income_total',
                'yc_company_stats.income_goods',
                'yc_company_stats.income_services',
                'yc_company_stats.income_average',
                'yc_company_stats.income_average_services',
            ]);

        $result = Pagination::paginate(
            $query,
            $request,
            ['name'],
            [
                'name',
                'income_total',
                'income_goods',
                'income_services',
                'income_average',
                'income_average_services',
            ],
            [
                'disabled',
            ],
            tieBreaker: 'partners.name'
        );

        // Добавляем нумерацию для определения рейтинга
        $offset = ($result['page']['currentPage'] - 1) * $result['page']['perPage'];
        foreach ($result['list'] as $index => $item) {
            $item->row_number = $offset + $index + 1;
        }

        $result['list'] = StatisticsPerformanceListResource::collection($result['list']);

        return JsonResponse::Send($result);
    }

    public function export(Request $request): array
    {
        $date = $request->input('filters.date');

        $partnerPerformance = Partner::query()
            ->leftJoin('yc_company_stats', function ($join) use ($date) {
                $join->on('partners.yclients_id', '=', 'yc_company_stats.company_id')
                    ->where('yc_company_stats.start_date', '=', $date);
            })
            ->select([
                'partners.id',
                'partners.name',
                'partners.disabled',
                'partners.yclients_id as company_id',

                'yc_company_stats.income_total',
                'yc_company_stats.income_goods',
                'yc_company_stats.income_services',
                'yc_company_stats.income_average',
                'yc_company_stats.income_average_services',
                'yc_company_stats.client_new',
                'yc_company_stats.client_return',
                'yc_company_stats.client_lost',
            ])
            ->orderByDesc('yc_company_stats.income_total')
            ->orderBy('partners.name')
            ->get();

        return StatisticsPerformanceExportResource::collection($partnerPerformance)->resolve();
    }
}
