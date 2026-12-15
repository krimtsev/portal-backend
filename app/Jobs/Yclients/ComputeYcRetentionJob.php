<?php

declare(strict_types=1);

namespace App\Jobs\Yclients;

use App\Enums\QueueName;
use App\Jobs\Middleware\ThrottleJobSleep;
use App\Services\Yclients\YcRetentionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ComputeYcRetentionJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Количество попыток выполнения */
    public int $tries = 3;

    /** Таймаут выполнения */
    public int $timeout = 120;

    public function __construct(
        public readonly int $companyId,
        public readonly string $startDate,
        public readonly string $endDate,
    ) {
        $this->onQueue(QueueName::YCLIENTS->value);
    }

    public function middleware(): array
    {
        return [ThrottleJobSleep::forYclients()];
    }

    /**
     * Уникальный ID задачи для предотвращения race conditions.
     */
    public function uniqueId(): string
    {
        return "yc_retention_{$this->companyId}_{$this->startDate}_{$this->endDate}";
    }

    /**
     * Стратегия ожидания между повторами.
     */
    public function backoff(): array
    {
        return [10, 60, 120];
    }

    public function handle(YcRetentionService $service): void
    {
        $service->computeAndStore(
            $this->companyId,
            $this->startDate,
            $this->endDate,
        );
    }

    public function failed(Throwable $exception): void
    {
        Log::channel('yclients')
            ->critical('Расчёт возвращаемости YClients завершился неудачей.', [
                'company_id' => $this->companyId,
                'start_date' => $this->startDate,
                'end_date'   => $this->endDate,
                'error'      => $exception->getMessage(),
            ]);
    }
}
