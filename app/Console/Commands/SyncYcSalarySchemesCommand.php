<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\QueueName;
use App\Jobs\Yclients\ProcessPartnerSalarySchemesJob;
use App\Models\Partner\Partner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Throwable;

final class SyncYcSalarySchemesCommand extends Command
{
    protected $signature = 'yclients:sync-salary-schemes
                            {--company_id= : Конкретный ID компании из YClients}
                            {--silent : Не отправлять уведомления}';

    protected $description = 'Синхронизация схем расчета зарплаты из YClients';

    public function handle(): int
    {
        if (!config('jobs.yclients.salary_schemes')) {
            $this->warn('Синхронизация отключена.');

            return self::SUCCESS;
        }

        $skipNotification = (bool) $this->option('silent');

        $query = Partner::query()->withActiveYclients();

        if ($companyId = $this->option('company_id')) {
            $query->where('yclients_id', (int) $companyId);
        }

        $partners = $query->get(['id', 'yclients_id']);

        if ($partners->isEmpty()) {
            $this->warn('Нет активных партнеров с привязанным yclients_id для обработки.');

            return self::SUCCESS;
        }

        $this->info('Активных партнеров: ' . $partners->count());
        $this->info("Стартует отправка {$partners->count()} задач в очередь...");

        $bar = $this->output->createProgressBar($partners->count());
        $bar->start();

        $jobs = [];
        foreach ($partners as $partner) {
            $jobs[] = new ProcessPartnerSalarySchemesJob(
                companyId: (int) $partner->yclients_id,
                skipNotification: $skipNotification,
            );
            $bar->advance();
        }

        Bus::batch($jobs)
            ->name('Сбор схем расчета зарплаты YClients')
            ->onQueue(QueueName::YCLIENTS->value)
            ->allowFailures()
            ->catch(function (Throwable $e) {
                Log::channel('yclients')
                    ->error("Критический сбой пакета схем расчета зарплаты: {$e->getMessage()}");
            })
            ->finally(function () {
                Log::channel('yclients')
                    ->info('Пакет синхронизации схем расчета зарплаты завершен.');
            })
            ->dispatch();

        $bar->finish();
        $this->newLine(2);
        $this->info('Все задачи успешно распределены.');

        return self::SUCCESS;
    }
}
