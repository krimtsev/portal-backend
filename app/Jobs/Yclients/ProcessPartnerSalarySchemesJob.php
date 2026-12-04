<?php

declare(strict_types=1);

namespace App\Jobs\Yclients;

use App\Enums\QueueName;
use App\Integrations\Yclients\Resources\Salary\SalaryResource;
use App\Integrations\Yclients\YclientsException;
use App\Jobs\Middleware\ThrottleJobSleep;
use App\Services\Yclients\SyncYcSalarySchemeService;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ProcessPartnerSalarySchemesJob implements ShouldBeUnique, ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Количество попыток выполнения */
    public int $tries = 3;

    /** Таймаут выполнения */
    public int $timeout = 60;

    public int $uniqueFor = 120;

    public function __construct(
        public readonly int $companyId,
        public readonly bool $skipNotification,
    ) {
        $this->onQueue(QueueName::YCLIENTS->value);
    }

    public function middleware(): array
    {
        return [ThrottleJobSleep::forYclients()];
    }

    public function uniqueId(): string
    {
        return "yc_partner_salary_schemes_{$this->companyId}";
    }

    /**
     * Стратегия ожидания между повторами (Exponential/Step Backoff).
     * Первая ошибка — ждем 10 сек, вторая — 60 сек, третья — 120 сек.
     */
    public function backoff(): array
    {
        return [10, 60, 120];
    }

    /**
     * @throws Throwable
     * @throws YclientsException
     */
    public function handle(
        SalaryResource $salaryResource,
        SyncYcSalarySchemeService $syncService,
    ): void {
        if ($this->batch()?->cancelled()) {
            return;
        }

        try {
            $rawResponse = $salaryResource->getSalaryList(
                $this->companyId
            );

            $items = $rawResponse['data'] ?? [];

            if (!is_array($items)) {
                return;
            }

            $salaryIds = array_values(array_filter(array_column($items, 'id')));

            $syncService->deleteMissingSchemes(
                companyId: $this->companyId,
                activeSalaryIds: $salaryIds,
                skipNotification: $this->skipNotification,
            );

            if (empty($salaryIds)) {
                return;
            }

            $subJobs = array_map(
                fn (int $salaryId) => new SyncYcSalarySchemeJob(
                    companyId: $this->companyId,
                    salaryId: $salaryId,
                    skipNotification: $this->skipNotification
                ),
                $salaryIds
            );

            foreach (array_chunk($subJobs, 25) as $chunk) {
                $this->batch()?->add($chunk);
            }
        } catch (Throwable $e) {
            Log::error("Ошибка получения списка схем для компании {$this->companyId}: {$e->getMessage()}");
            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::channel('yclients')
            ->critical('Синхронизация списка схем YClients завершилась с ошибкой.', [
                'company_id' => $this->companyId,
                'error'      => $exception->getMessage(),
            ]);
    }
}
