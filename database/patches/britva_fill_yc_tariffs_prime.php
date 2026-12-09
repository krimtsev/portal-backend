<?php

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * php artisan tinker database/patches/britva_fill_yc_tariffs_prime.php
 */
$startDate = '2026-01-01';
$now = Carbon::now();

$newFilterServices = [
    19277278 => 'ВОСК (ОДНА ЗОНА) (PRIME)',
    19277277 => 'ВОСК (КОМПЛЕКС) (PRIME)',
    19277283 => 'УКЛАДКА БЕЗ СТРИЖКИ (PRIME)',
    19277279 => 'ДЕТОКС КОЖИ ГОЛОВЫ GRAHAM HILL (PRIME)',
    19277281 => 'ТОНИРОВАНИЕ БОРОДЫ (PRIME)',
    19277282 => 'ТОНИРОВАНИЕ ГОЛОВЫ (PRIME)',
    19277280 => 'КОМПЛЕКСНЫЙ УХОД ЗА КОЖЕЙ ГОЛОВЫ SOLOMON’S (PRIME)',
    30267420 => 'ПАТЧИ (PRIME)',
    19277317 => 'ПРЕМИАЛЬНЫЙ УХОД ЗА ЛИЦОМ LONDON GROOMING (PRIME)',
    19277315 => 'ПРЕМИАЛЬНЫЙ ИТАЛЬЯНСКИЙ УХОД ЗА ЛИЦОМ DEPOT (PRIME)',
];

$insertedCount = 0;

foreach ($newFilterServices as $id => $title) {
    DB::table('yc_tariffs')->updateOrInsert(
        [
            'service_id' => $id,
            'start_date' => $startDate,
        ],
        [
            'title'      => $title,
            'cost'       => null,
            'end_date'   => null,
            'disabled'   => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]
    );
    $insertedCount++;
}

echo "Таблица yc_tariffs успешно дополнена PRIME. Добавлено/обновлено записей: {$insertedCount}.\n";
