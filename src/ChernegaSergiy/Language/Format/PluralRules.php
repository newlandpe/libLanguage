<?php

declare(strict_types=1);

namespace ChernegaSergiy\Language\Format;

use function abs;
use function explode;
use function strtolower;

final class PluralRules {

    public static function select(string $locale, int|float $number): string {
        $lang = explode('-', strtolower(str_replace('_', '-', $locale)))[0];
        $abs = abs((float)$number);
        $int = (int)$abs;
        $isInt = ($abs == (float)$int);
        $mod10 = $int % 10;
        $mod100 = $int % 100;

        return match ($lang) {
            'uk', 'ru', 'be', 'hr', 'sr', 'bs' => self::eastSlavic($isInt, $mod10, $mod100),
            'pl' => self::polish($isInt, $int, $mod10, $mod100),
            'cs', 'sk' => self::czechSlovak($isInt, $int),
            'fr', 'pt' => ($int === 0 || $int === 1) ? 'one' : 'other',
            'ar' => self::arabic($abs, $isInt, $mod100),
            'zh', 'ja', 'ko', 'vi', 'th', 'id', 'ms' => 'other',
            default => ($isInt && $int === 1) ? 'one' : 'other',
        };
    }

    private static function eastSlavic(bool $isInt, int $mod10, int $mod100): string {
        if (!$isInt) {
            return 'other';
        }
        if ($mod10 === 1 && $mod100 !== 11) {
            return 'one';
        }
        if ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) {
            return 'few';
        }
        return 'many';
    }

    private static function polish(bool $isInt, int $int, int $mod10, int $mod100): string {
        if (!$isInt) {
            return 'other';
        }
        if ($int === 1) {
            return 'one';
        }
        if ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) {
            return 'few';
        }
        return 'many';
    }

    private static function czechSlovak(bool $isInt, int $int): string {
        if (!$isInt) {
            return 'many';
        }
        if ($int === 1) {
            return 'one';
        }
        if ($int >= 2 && $int <= 4) {
            return 'few';
        }
        return 'other';
    }

    private static function arabic(float $abs, bool $isInt, int $mod100): string {
        if ($abs == 0.0) {
            return 'zero';
        }
        if ($abs == 1.0) {
            return 'one';
        }
        if ($abs == 2.0) {
            return 'two';
        }
        if ($isInt && $mod100 >= 3 && $mod100 <= 10) {
            return 'few';
        }
        if ($isInt && $mod100 >= 11 && $mod100 <= 99) {
            return 'many';
        }
        return 'other';
    }
}
