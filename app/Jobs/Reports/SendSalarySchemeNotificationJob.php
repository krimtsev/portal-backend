<?php

declare(strict_types=1);

namespace App\Jobs\Reports;

use App\Integrations\Telegram\Support\TelegramTargetResolver;
use App\Integrations\Telegram\TelegramManager;
use App\Jobs\Middleware\ThrottleJobSleep;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class SendSalarySchemeNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(
        public readonly int $companyId,
        public readonly int $salaryId,
        public readonly string $message,
    ) {}

    public function middleware(): array
    {
        return [ThrottleJobSleep::forTelegram()];
    }

    public function uniqueId(): string
    {
        $messageHash = md5($this->message);

        return "send_salary_scheme_notification_{$this->companyId}_{$this->salaryId}_{$messageHash}";
    }

    public function backoff(): array
    {
        return [10, 60, 120];
    }

    public function handle(TelegramManager $telegram): void
    {
        $target = TelegramTargetResolver::resolve(
            channelName: 'salary_scheme_updates'
        );

        $bot = $telegram->bot($target->botName);

        $response = $bot->sendMessage([
            'chat_id' => $target->chatId,
            'text'    => $this->message,
        ]);

        if (!$response->ok) {
            throw new RuntimeException(
                "Failed to send Telegram message (Code: {$response->errorCode}): {$response->errorDescription}"
            );
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::channel('telegram')->critical(
            'Отправка уведомления об изменении схемы расчёта зарплаты в Telegram завершилась ошибкой.',
            [
                'company_id' => $this->companyId,
                'salary_id'  => $this->salaryId,
                'error'      => $exception->getMessage(),
                'message'    => $this->message,
            ]
        );
    }
}
