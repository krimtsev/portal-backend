<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Helpers\PeriodResolutionService;
use App\Jobs\Yclients\ComputeYcRetentionJob;
use App\Models\Partner\Partner;
use Illuminate\Console\Command;
use Throwable;

final class ComputeYcRetentionCommand extends Command
{
    protected $signature = 'yclients:compute-retention
                            {--month= : Полный месяц в формате YYYY-MM}
                            {--company_id= : Конкретный ID компании из YClients (yclients_id)}';

    protected $description = 'Расчёт возвращаемости (retention) компании за месяц из локальных данных yc_records';

    public function handle(PeriodResolutionService $periodService): int
    {
        if (!config('jobs.yclients.retention')) {
            $this->warn('Расчёт возвращаемости отключен в конфигурации.');

            return self::SUCCESS;
        }

        try {
            $month = $this->option('month') ?? now()->subMonth()->startOfMonth()->format('Y-m');
            [$startDate, $endDate] = $periodService->resolveMonthBounds(
                month: $month
            );
        } catch (Throwable $e) {
            $this->error('Ошибка параметров: ' . $e->getMessage());

            return self::FAILURE;
        }

        $query = Partner::query()->withActiveYclients();

        if ($companyId = $this->option('company_id')) {
            $query->where('yclients_id', $companyId);
        }

        $partners = $query->get(['id', 'yclients_id']);

        if ($partners->isEmpty()) {
            $this->warn('Нет активных партнеров с привязанным yclients_id для обработки.');

            return self::SUCCESS;
        }

        $totalJobs = $partners->count();
        $this->info("Период определен: с {$startDate} по {$endDate}. Активных партнеров: {$totalJobs}");
        $this->info("Стартует отправка {$totalJobs} задач в очередь...");

        $bar = $this->output->createProgressBar($totalJobs);
        $bar->start();

        foreach ($partners as $partner) {
            ComputeYcRetentionJob::dispatch(
                (int) $partner->yclients_id,
                $startDate,
                $endDate,
            );

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->info('Все задачи успешно распределены.');

        return self::SUCCESS;
    }
}
