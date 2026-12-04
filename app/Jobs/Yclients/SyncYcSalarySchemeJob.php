<?php

declare(strict_types=1);

namespace App\Jobs\Yclients;

use App\Enums\QueueName;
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

final class SyncYcSalarySchemeJob implements ShouldBeUnique, ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public int $uniqueFor = 120;

    public function __construct(
        public readonly int $companyId,
        public readonly int $salaryId,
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
        return "yc_salary_scheme_{$this->companyId}_{$this->salaryId}";
    }

    public function backoff(): array
    {
        return [10, 60, 120];
    }

    /**
     * @throws Throwable
     * @throws YclientsException
     */
    public function handle(SyncYcSalarySchemeService $service): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        try {
            $service->sync(
                $this->companyId,
                $this->salaryId,
                $this->skipNotification,
            );
        } catch (Throwable $e) {
            Log::error("Сбой синхронизации схемы {$this->salaryId} компании {$this->companyId}: {$e->getMessage()}");
            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::channel('yclients')
            ->critical('Синхронизация схемы YClients завершилась с ошибкой.', [
                'company_id' => $this->companyId,
                'salary_id'  => $this->salaryId,
                'error'      => $exception->getMessage(),
            ]);
    }
}
