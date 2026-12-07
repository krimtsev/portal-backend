<?php

declare(strict_types=1);

namespace App\Services\Statistics;

use App\Models\Yclients\YcRecordService;
use App\Models\Yclients\YcTariff;
use Carbon\Carbon;
use Illuminate\Support\Collection;

final class StatisticsStaffServicesService
{
    /**
     * Каталог доступных услуг за месяц (из yc_tariffs) + фактическое потребление
     * из yc_record_services с теми же фильтрами, что и additional_services
     * в StatisticsStaffDetailsService::getRecordsStats().
     *
     * Сумма 'total' по всем строкам = additional_services.
     */
    public function getStaffServices(int $companyId, int $staffId, string $date): Collection
    {
        $monthStart = Carbon::parse($date)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        // Каталог: [service_id => title] из yc_tariffs, активных в этом месяце
        $tariffs = $this->getAvailableServices($monthStart, $monthEnd);

        // Факт: [service_id => (title, count, sum)] из yc_record_services
        // без attendance/deleted, SUM(tariff_cost), без whereIn
        $stats = $this->getServicesStats(
            $companyId,
            $staffId,
            $monthStart->format('Y-m-d H:i:s'),
            $monthEnd->format('Y-m-d H:i:s'),
        );

        return $tariffs->keys()
            ->values()
            ->map(fn (int $serviceId) => $this->mapToStat(
                $serviceId,
                $tariffs->get($serviceId),
                $stats->get($serviceId),
            ))
            ->sortBy([
                ['count', 'desc'],
                ['title', 'asc'],
            ])
            ->values();
    }

    /**
     * @return Collection<int, string> [service_id => title]
     */
    private function getAvailableServices(Carbon $monthStart, Carbon $monthEnd): Collection
    {
        return YcTariff::query()
            ->where('start_date', '<=', $monthEnd->format('Y-m-d'))
            ->where(function ($q) use ($monthStart) {
                $q->whereNull('end_date')
                    ->orWhere('end_date', '>=', $monthStart->format('Y-m-d'));
            })
            ->orderByDesc('start_date')
            ->get()
            ->unique('service_id')
            ->mapWithKeys(fn (YcTariff $t) => [(int) $t->service_id => (string) $t->title]);
    }

    /**
     * @return Collection<int, object{title: string, total_count: int, total_sum: float}>
     */
    private function getServicesStats(int $companyId, int $staffId, string $start, string $end): Collection
    {
        return YcRecordService::query()
            ->join('yc_records', 'yc_record_services.record_id', '=', 'yc_records.record_id')
            ->where('yc_records.company_id', $companyId)
            ->where('yc_records.staff_id', $staffId)
            ->whereBetween('yc_records.datetime', [$start, $end])
            // НЕ добавляем attendance = 1 и deleted = false — их нет в additional_services
            ->select('yc_record_services.service_id')
            ->selectRaw('MAX(yc_record_services.title) as title')
            ->selectRaw('SUM(yc_record_services.amount) as total_count')
            ->selectRaw('SUM(yc_record_services.tariff_cost) as total_sum')
            ->groupBy('yc_record_services.service_id')
            ->get()
            ->keyBy(fn ($row) => (int) $row->service_id);
    }

    private function mapToStat(int $serviceId, string $tariffTitle, ?object $stat): object
    {
        return (object) [
            'service_id' => $serviceId,
            'title'      => $tariffTitle,
            'count'      => (int) ($stat->total_count ?? 0),
            'total'      => round((float) ($stat->total_sum ?? 0), 2),
        ];
    }
}
