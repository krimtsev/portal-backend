<?php

namespace App\Console\Commands;

use App\Helpers\PeriodResolutionService;
use App\Integrations\Yclients\Resources\Analytics\DTO\CompanyStatsResponse;
use App\Models\Partner\Partner;
use App\Services\Yclients\SyncYcCompanyStatService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use SplFileObject;
use Symfony\Component\Console\Helper\TableSeparator;
use Throwable;

final class YcCompanyStatsReportCommand extends Command
{
    /** Пауза между запросами, чтобы не превысить лимит YClients */
    private const REQUEST_PAUSE_MICROSECONDS = 300_000;

    private const TOTAL_COLUMNS = ['Выручка', 'Услуги', 'Товары'];

    protected $signature = 'yclients:company-stats
                            {--from= : Начало периода в формате YYYY-MM-DD}
                            {--to= : Конец периода в формате YYYY-MM-DD (включительно)}
                            {--company_id= : Конкретный ID компании из YClients (yclients_id)}
                            {--csv= : Путь к CSV-файлу для выгрузки результата}';

    protected $description = 'Вывод основных показателей компаний из YClients за произвольный период без записи в базу';

    public function handle(
        PeriodResolutionService $periodService,
        SyncYcCompanyStatService $statService,
    ): int {
        try {
            [$startDate, $endDate] = $periodService->resolveRange(
                from: (string) $this->option('from'),
                to: (string) $this->option('to'),
            );
        } catch (Throwable $e) {
            $this->error('Ошибка параметров: ' . $e->getMessage());

            return self::FAILURE;
        }

        $query = Partner::query()->withActiveYclients();

        if ($companyId = $this->option('company_id')) {
            $query->where('yclients_id', $companyId);
        }

        $partners = $query->get(['id', 'name', 'yclients_id'])->unique('yclients_id');

        if ($partners->isEmpty()) {
            $this->warn('Нет активных партнеров с привязанным yclients_id для обработки.');

            return self::SUCCESS;
        }

        $this->info("Период: с {$startDate} по {$endDate}. Активных партнеров: {$partners->count()}");

        $rows = [];
        $errors = [];

        $bar = $this->output->createProgressBar($partners->count());
        $bar->start();

        foreach ($partners as $partner) {
            try {
                $stats = $statService->fetch((int) $partner->yclients_id, $startDate, $endDate);

                if ($stats === null) {
                    $errors[] = "{$partner->name} ({$partner->yclients_id}): пустой ответ";
                } else {
                    $rows[] = $this->makeRow($partner, $stats);
                }
            } catch (Throwable $e) {
                $errors[] = "{$partner->name} ({$partner->yclients_id}): " . Str::limit($e->getMessage(), 300);
            }

            $bar->advance();
            usleep(self::REQUEST_PAUSE_MICROSECONDS);
        }

        $bar->finish();
        $this->newLine(2);

        $rows = collect($rows)->sortByDesc('Выручка')->values();

        if ($rows->isNotEmpty()) {
            $this->renderTable($rows);
        }

        if ($errors) {
            $this->newLine();
            $this->warn('Не удалось получить данные (в итог не вошли): ' . count($errors));

            foreach ($errors as $error) {
                $this->line(" - {$error}");
            }
        }

        if ($rows->isEmpty()) {
            return self::FAILURE;
        }

        if ($path = $this->option('csv')) {
            try {
                $this->writeCsv($path, $rows);
            } catch (Throwable $e) {
                $this->error('Не удалось сохранить CSV: ' . $e->getMessage());

                return self::FAILURE;
            }

            $this->info("CSV сохранен: {$path}");
        }

        return self::SUCCESS;
    }

    /**
     * @return array<string, int|float|string>
     */
    private function makeRow(Partner $partner, CompanyStatsResponse $stats): array
    {
        return [
            'Филиал'        => (string) $partner->name,
            'ID'            => (int) $partner->yclients_id,
            'Выручка'       => $stats->income_total_stats->current_sum,
            'Услуги'        => $stats->income_services_stats->current_sum,
            'Товары'        => $stats->income_goods_stats->current_sum,
            'Ср. чек'       => $stats->income_average_stats->current_sum,
            'Заполн. %'     => $stats->fullness_stats->current_percent,
            'Всего записей' => $stats->record_stats->current_total_count,
            'Новые'         => $stats->client_stats->new_count,
            'Вернувшиеся'   => $stats->client_stats->return_count,
        ];
    }

    private function renderTable(Collection $rows): void
    {
        $headers = array_keys($rows->first());

        $total = array_map(
            fn (string $column) => in_array($column, self::TOTAL_COLUMNS, true)
                ? $this->formatNumber($rows->sum($column))
                : '',
            array_combine($headers, $headers)
        );
        $total['Филиал'] = 'Итого';

        $formatted = $rows->map(fn (array $row) => array_map(
            fn (int|float|string $value) => is_float($value) ? $this->formatNumber($value) : $value,
            $row
        ));

        $this->table($headers, [...$formatted->all(), new TableSeparator(), array_values($total)]);
    }

    private function formatNumber(float $value): string
    {
        return number_format($value, 2, ',', ' ');
    }

    /**
     * Разделитель ";", десятичная запятая и BOM - чтобы файл сразу открывался в Excel
     */
    private function writeCsv(string $path, Collection $rows): void
    {
        $file = new SplFileObject($path, 'w');
        $file->fwrite("\xEF\xBB\xBF");
        $file->fputcsv(array_keys($rows->first()), ';');

        foreach ($rows as $row) {
            $file->fputcsv(array_map(
                fn (int|float|string $value) => is_float($value) ? number_format($value, 2, ',', '') : $value,
                array_values($row)
            ), ';');
        }
    }
}
