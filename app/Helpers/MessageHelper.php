<?php

namespace App\Helpers;

use Illuminate\Support\Str;

class MessageHelper
{
    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        // Преобразуем любые переносы в единые \n
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        // Убираем пробелы в начале каждой строки
        $value = preg_replace('/^[ \t]+/m', '', $value);

        // Схлопываем 3 и более переносов в два
        $value = preg_replace("/\n{3,}/", "\n\n", $value);

        // Схлопываем несколько пробелов подряд в один
        $value = preg_replace('/[ \t]{2,}/', ' ', $value);

        // Обрезаем пробелы и переносы в начале и конце всего текста
        return trim($value);
    }

    /**
     * Для текста из недоверенных источников:
     * символы, которыми открывают тег или выходят из атрибута, заменяются на похожие
     */
    public static function sanitize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return strtr($value, ['<' => '‹', '>' => '›', '"' => '”', "'" => '’']);
    }

    // Буквы и цифры любого языка, пробел, дефисы, апострофы, точки и запятые.
    // \x{200C} и \x{200D} — невидимые соединители внутри персидских и индийских имён
    public static function personName(string $value): string
    {
        return Str::squish((string) preg_replace('/[^\p{L}\p{M}\p{N}\p{Pd}\s\'’`´׳״.,·・\x{200C}\x{200D}]+/u', '', $value));
    }

    // Буквы, цифры, пробел и дефис. \p{M} нужен для «й» и «ё», набранных двумя символами
    public static function plainText(string $value): string
    {
        return Str::squish((string) preg_replace('/[^\p{L}\p{M}0-9\s\-]+/u', '', $value));
    }

    // Убираем пробелы между разрядами, запятую считаем десятичным разделителем
    public static function decimalNumber(string $value): string
    {
        return str_replace(',', '.', (string) preg_replace('/\s+/u', '', $value));
    }
}
