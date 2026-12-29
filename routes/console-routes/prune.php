<?php

use App\Models\User\ExternalAccessToken;

/**
 * Очистка устаревших данных
 */

/**
 * Удаляем просроченные токены внешнего сервиса
 */
Schedule::command('model:prune', ['--model' => [ExternalAccessToken::class]])
    ->timezone('Europe/Moscow')
    ->dailyAt('02:00');

/**
 * Удаляем задачи, которые зависли старшее 30 дней
 */
Schedule::command('queue:prune-batches --hours=720')
    ->timezone('Europe/Moscow')
    ->dailyAt('11:00');

/**
 * Удаляем старые файлы добавленные в Рассылке сообщений
 */
Schedule::command('clear:broadcasts --days=120')
    ->timezone('Europe/Moscow')
    ->monthly();
