<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('yc_company_retention', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('company_id');

            $table->date('period_start');   // начало окна "текущих" клиентов
            $table->date('period_end');     // конец окна "текущих" клиентов

            $table->date('past_start');     // начало окна "прошлых" клиентов
            $table->date('past_end');       // конец окна "прошлых" клиентов

            // Прошлые клиенты
            $table->unsignedInteger('past_clients')->default(0);

            // Повторные клиенты
            $table->unsignedInteger('returning_clients')->default(0);

            // Готовая метрика для быстрых AVG/MAX.
            $table->decimal('retention_percent', 5, 2)->default(0);

            // Когда посчитали — чтобы видеть устаревшие строки.
            $table->timestamp('computed_at')->useCurrent();

            // Композитный PK: одна строка на компанию на конец периода.
            $table->unique(['company_id', 'period_end'], 'yc_company_retention_company_period_unique');

            // Для агрегатов "avg/max по партнёрам за месяц".
            $table->index('period_end', 'yc_company_retention_period_end_idx');

            // Для "все retention компании за год".
            $table->index(['company_id', 'period_start'], 'yc_company_retention_company_period_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('yc_company_retention');
    }
};
