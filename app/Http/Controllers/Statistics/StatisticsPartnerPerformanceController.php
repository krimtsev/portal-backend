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
use Illuminate\Support\Carbon;

final class StatisticsPartnerPerformanceController extends Controller
{
    public function list(Request $request): \Illuminate\Http\JsonResponse
    {
        $date = $request->input('filters.date');
        $retentionPeriodEnd = Carbon::parse($date)->endOfMonth()->toDateString();

        $query = Partner::query()
            ->leftJoin('yc_company_stats', function ($join) use ($date) {
                $join->on('partners.yclients_id', '=', 'yc_company_stats.company_id')
                    ->where('yc_company_stats.start_date', '=', $date);
            })
            ->leftJoin('yc_company_retention', function ($join) use ($retentionPeriodEnd) {
                $join->on('partners.yclients_id', '=', 'yc_company_retention.company_id')
                    ->where('yc_company_retention.period_end', '=', $retentionPeriodEnd);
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

                'yc_company_retention.retention_percent',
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
                'retention_percent',
            ],
            [
                'disabled',
                'tariff',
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
        $retentionPeriodEnd = Carbon::parse($date)->endOfMonth()->toDateString();

        $partnerPerformance = Partner::query()
            ->leftJoin('yc_company_stats', function ($join) use ($date) {
                $join->on('partners.yclients_id', '=', 'yc_company_stats.company_id')
                    ->where('yc_company_stats.start_date', '=', $date);
            })
            ->leftJoin('yc_company_retention', function ($join) use ($retentionPeriodEnd) {
                $join->on('partners.yclients_id', '=', 'yc_company_retention.company_id')
                    ->where('yc_company_retention.period_end', '=', $retentionPeriodEnd);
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

                'yc_company_retention.retention_percent',
            ])
            ->orderByDesc('yc_company_stats.income_total')
            ->orderBy('partners.name')
            ->get();

        return StatisticsPerformanceExportResource::collection($partnerPerformance)->resolve();
    }
}
