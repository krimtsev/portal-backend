<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('yc_salary_schemes', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('salary_id')->unique();

            $table->unsignedBigInteger('company_id');

            $table->string('title');

            $table->boolean('is_use_discount')->default(false);

            // Базовые настройки услуг (service_rules)
            $table->decimal('service_value', 10, 2)->default(0);
            $table->tinyInteger('service_type')->default(0); // 0 - проценты, 1 - рубли
            $table->boolean('service_use_net_cost')->default(false);

            // Базовые настройки товаров (goods_rules)
            $table->decimal('goods_value', 10, 2)->default(0);
            $table->tinyInteger('goods_type')->default(0); // 0 - проценты, 1 - рубли
            $table->boolean('goods_use_net_cost')->default(false);

            // Фиксированный оклад (period_rules)
            $table->decimal('fix_for_period', 10, 2)->default(0);
            $table->string('period_name', 20)->default('hour'); // hour | day | month

            // Гарантированный минимум (guarantee_minimum_rules)
            $table->decimal('min_salary_fix', 10, 2)->default(0);
            $table->tinyInteger('min_salary_period_type')->default(0); // 0 - day | 1 - month

            // Процент от оборота или прибыли (retro_bonus_rules)
            $table->decimal('retro_bonus_percent', 10, 2)->default(0);
            $table->tinyInteger('retro_bonus_targets_type')->default(0); // 0 - услуги, 1 - товары, 2 - услуги и товары
            $table->boolean('retro_bonus_use_net_cost')->default(false); // false - дневной оборот, true - дневная прибыль филиала

            $table->timestamps();

            $table->unique(['company_id', 'salary_id'], 'yc_salary_schemes_company_salary_unique');
        });

        Schema::create('yc_salary_scheme_service', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('salary_id');

            $table->unsignedBigInteger('company_id');

            $table->foreign('salary_id')
                ->references('salary_id')
                ->on('yc_salary_schemes')
                ->cascadeOnDelete();

            $table->unsignedBigInteger('item_id')->default(0);

            $table->unsignedBigInteger('category_id')->default(0);

            $table->tinyInteger('type')->default(0); // 0 - проценты, 1 - рубли

            $table->decimal('value', 10, 2)->default(0);

            $table->timestamps();

            $table->unique(['salary_id', 'category_id', 'item_id'], 'yc_salary_scheme_service_unique');
        });

        Schema::create('yc_salary_scheme_goods', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('salary_id');

            $table->unsignedBigInteger('company_id');

            $table->foreign('salary_id')
                ->references('salary_id')
                ->on('yc_salary_schemes')
                ->cascadeOnDelete();

            $table->unsignedBigInteger('item_id')->default(0);

            $table->unsignedBigInteger('category_id')->default(0);

            $table->tinyInteger('type')->default(0); // 0 - проценты, 1 - рубли

            $table->decimal('value', 10, 2)->default(0);

            $table->timestamps();

            $table->unique(['salary_id', 'category_id', 'item_id'], 'yc_salary_scheme_goods_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('yc_salary_scheme_goods');
        Schema::dropIfExists('yc_salary_scheme_service');
        Schema::dropIfExists('yc_salary_schemes');
    }
};
