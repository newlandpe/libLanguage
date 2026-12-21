<?php

declare(strict_types=1);

namespace ChernegaSergiy\Language\Format;

use function array_key_exists;
use function explode;
use function is_float;
use function is_int;
use function is_numeric;
use function preg_match;
use function str_starts_with;
use function strlen;
use function strpos;
use function strtolower;
use function substr;
use function trim;

final class MessageFormatter {

    /**
     * Formats an ICU MessageFormat pattern in pure PHP without ext-intl.
     *
     * @param array<int|string, mixed> $args
     */
    public static function format(string $locale, string $pattern, array $args = []): string {
        return self::formatSegment($locale, $pattern, $args, null);
    }

    /**
     * @param array<int|string, mixed> $args
     */
    private static function formatSegment(
        string $locale,
        string $pattern,
        array $args,
        int|float|null $pluralNumber
    ): string {
        $len = strlen($pattern);
        $i = 0;
        $out = '';

        while ($i < $len) {
            $ch = $pattern[$i];

            if ($ch === "'") {
                if ($i + 1 < $len) {
                    $next = $pattern[$i + 1];
                    if ($next === "'") {
                        $out .= "'";
                        $i += 2;
                        continue;
                    }
                    if ($next === '{' || $next === '}' || ($next === '#' && $pluralNumber !== null)) {
                        $i++;
                        while ($i < $len) {
                            if ($pattern[$i] === "'") {
                                if ($i + 1 < $len && $pattern[$i + 1] === "'") {
                                    $out .= "'";
                                    $i += 2;
                                    continue;
                                }
                                $i++;
                                break;
                            }
                            $out .= $pattern[$i];
                            $i++;
                        }
                        continue;
                    }
                }
                $out .= "'";
                $i++;
                continue;
            }

            if ($ch === '#' && $pluralNumber !== null) {
                $out .= self::formatNumber($pluralNumber);
                $i++;
                continue;
            }

            if ($ch === '{') {
                $close = self::findClosingBrace($pattern, $i, $pluralNumber !== null);
                if ($close === null) {
                    $out .= '{';
                    $i++;
                    continue;
                }

                $inner = substr($pattern, $i + 1, $close - $i - 1);
                $out .= self::formatExpression($locale, $inner, $args, $pluralNumber);
                $i = $close + 1;
                continue;
            }

            $out .= $ch;
            $i++;
        }

        return $out;
    }

    /**
     * @param array<int|string, mixed> $args
     */
    private static function formatExpression(
        string $locale,
        string $expr,
        array $args,
        int|float|null $outerPluralNumber
    ): string {
        $commaPos = strpos($expr, ',');
        if ($commaPos === false) {
            $name = trim($expr);
            if ($name === '') {
                return '{' . $expr . '}';
            }
            if (array_key_exists($name, $args)) {
                return self::stringify($args[$name]);
            }
            return '{' . $expr . '}';
        }

        $parts = explode(',', $expr, 3);
        $name = trim($parts[0]);
        $type = strtolower(trim($parts[1]));
        $body = $parts[2] ?? '';

        if ($type === 'plural' && $body !== '') {
            return self::formatPlural($locale, $name, $body, $args);
        }

        if ($type === 'select' && $body !== '') {
            return self::formatSelect($locale, $name, $body, $args, $outerPluralNumber);
        }

        if (array_key_exists($name, $args)) {
            return self::stringify($args[$name]);
        }

        return '{' . $expr . '}';
    }

    /**
     * @param array<int|string, mixed> $args
     */
    private static function formatPlural(
        string $locale,
        string $name,
        string $body,
        array $args
    ): string {
        $offset = 0;
        $cursor = 0;
        if (preg_match('/^\s*offset\s*:\s*(-?\d+(?:\.\d+)?)\s*/i', $body, $matches) === 1) {
            $offsetVal = $matches[1];
            $offset = str_starts_with($offsetVal, '-') || str_contains($offsetVal, '.')
                ? (float)$offsetVal
                : (int)$offsetVal;
            $cursor = strlen($matches[0]);
        }

        $options = self::parseOptions($body, $cursor);
        if ($options === null || $options === []) {
            return array_key_exists($name, $args) ? self::stringify($args[$name]) : '{' . $name . '}';
        }

        $raw = self::toNumber($args[$name] ?? 0);
        $adjusted = $raw - $offset;
        $exactKey = '=' . self::formatNumber($raw);

        if (isset($options[$exactKey])) {
            $branch = $options[$exactKey];
        } else {
            $category = PluralRules::select($locale, $adjusted);
            $branch = $options[$category] ?? $options['other'] ?? '';
        }

        return self::formatSegment($locale, $branch, $args, $adjusted);
    }

    /**
     * @param array<int|string, mixed> $args
     */
    private static function formatSelect(
        string $locale,
        string $name,
        string $body,
        array $args,
        int|float|null $outerPluralNumber
    ): string {
        $options = self::parseOptions($body, 0);
        if ($options === null || $options === []) {
            return array_key_exists($name, $args) ? self::stringify($args[$name]) : '{' . $name . '}';
        }

        $selector = array_key_exists($name, $args) ? self::stringify($args[$name]) : '';
        $branch = $options[$selector] ?? $options['other'] ?? '';

        return self::formatSegment($locale, $branch, $args, $outerPluralNumber);
    }

    /**
     * Parses ICU selector{branch} pairs starting at $offset.
     *
     * @return array<string, string>|null
     */
    private static function parseOptions(string $body, int $offset): ?array {
        $len = strlen($body);
        $i = $offset;
        $options = [];

        while ($i < $len) {
            while ($i < $len && self::isWhitespace($body[$i])) {
                $i++;
            }
            if ($i >= $len) {
                break;
            }

            $keyStart = $i;
            while ($i < $len && !self::isWhitespace($body[$i]) && $body[$i] !== '{' && $body[$i] !== '}') {
                $i++;
            }
            $key = substr($body, $keyStart, $i - $keyStart);
            if ($key === '') {
                return null;
            }

            while ($i < $len && self::isWhitespace($body[$i])) {
                $i++;
            }
            if ($i >= $len || $body[$i] !== '{') {
                return null;
            }

            $close = self::findClosingBrace($body, $i, true);
            if ($close === null) {
                return null;
            }

            $options[$key] = substr($body, $i + 1, $close - $i - 1);
            $i = $close + 1;
        }

        return $options;
    }

    private static function findClosingBrace(string $pattern, int $openPos, bool $inPlural): ?int {
        $len = strlen($pattern);
        $depth = 0;
        $i = $openPos;

        while ($i < $len) {
            $ch = $pattern[$i];

            if ($ch === "'") {
                if ($i + 1 < $len) {
                    $next = $pattern[$i + 1];
                    if ($next === "'") {
                        $i += 2;
                        continue;
                    }
                    if ($next === '{' || $next === '}' || ($next === '#' && $inPlural)) {
                        $i++;
                        while ($i < $len) {
                            if ($pattern[$i] === "'") {
                                if ($i + 1 < $len && $pattern[$i + 1] === "'") {
                                    $i += 2;
                                    continue;
                                }
                                $i++;
                                break;
                            }
                            $i++;
                        }
                        continue;
                    }
                }
                $i++;
                continue;
            }

            if ($ch === '{') {
                $depth++;
            } elseif ($ch === '}') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }

            $i++;
        }

        return null;
    }

    private static function isWhitespace(string $ch): bool {
        return $ch === ' ' || $ch === "\t" || $ch === "\n" || $ch === "\r";
    }

    private static function toNumber(mixed $value): int|float {
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            $str = (string)$value;
            return str_contains($str, '.') ? (float)$str : (int)$str;
        }
        return 0;
    }

    private static function formatNumber(int|float $number): string {
        if (is_int($number)) {
            return (string)$number;
        }
        $int = (int)$number;
        if ($number == (float)$int) {
            return (string)$int;
        }
        return (string)$number;
    }

    private static function stringify(mixed $value): string {
        return (string)$value;
    }
}
