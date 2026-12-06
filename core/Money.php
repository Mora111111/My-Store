<?php

final class Money {
    public const CATALOG_MAX = 9999999999;
    public const ORDER_MAX = 999999999999;

    public static function minor(mixed $value, int $maximum = self::ORDER_MAX): ?int {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D', (string)$value, $parts)) {
            return null;
        }
        $cents = (int)$parts[1] * 100 + (int)str_pad($parts[2] ?? '', 2, '0');
        return $cents <= $maximum ? $cents : null;
    }

    public static function decimal(int $amount): string {
        return ($amount < 0 ? '-' : '') . intdiv(abs($amount), 100) . '.' . str_pad((string)abs($amount % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function formatCents(int $cents): string {
        return self::formatNumber($cents . 'e-2');
    }

    public static function formatNumber(mixed $value, int $maxDecimals = 2): string {
        if ($value === null || $value === '') {
            return '';
        }
        $number = is_float($value) ? (string)json_encode($value) : trim((string)$value);
        if (!preg_match('/^([+-]?)([0-9]*)(?:\.([0-9]*))?(?:[eE]([+-]?[0-9]+))?$/D', $number, $parts)
            || ($parts[2] . ($parts[3] ?? '')) === '') {
            return '0';
        }

        $digits = $parts[2] . ($parts[3] ?? '');
        $point = strlen($parts[2]) + (int)($parts[4] ?? 0);
        $maxDecimals = max(0, $maxDecimals);
        if ($point < -$maxDecimals || $point > strlen($digits) + 308) {
            return '0';
        }
        if ($point <= 0) {
            $digits = str_repeat('0', 1 - $point) . $digits;
            $point = 1;
        }

        $length = min(strlen($digits), $point + min($maxDecimals, strlen($digits)));
        $rounded = str_pad(substr($digits, 0, $length), $point, '0');
        if (isset($digits[$length]) && (int)$digits[$length] >= 5) {
            $prefix = rtrim($rounded, '9');
            $zeros = str_repeat('0', strlen($rounded) - strlen($prefix));
            if ($prefix === '') {
                $rounded = '1' . $zeros;
                $point++;
            } else {
                $rounded = substr($prefix, 0, -1) . ((int)substr($prefix, -1) + 1) . $zeros;
            }
        }

        $whole = ltrim(substr($rounded, 0, $point), '0') ?: '0';
        $fraction = rtrim(substr($rounded, $point), '0');
        $sign = $parts[1] === '-' && ($whole !== '0' || $fraction !== '') ? '-' : '';
        return $sign . $whole . ($fraction === '' ? '' : '.' . $fraction);
    }

    public static function proportional(int $amount, int $part, int $whole): int {
        if ($amount === 0 || $part === 0) {
            return 0;
        }
        $result = intdiv($amount, $whole) * $part;
        $remainder = $amount % $whole;
        $share = 0;
        $carry = 0;
        while ($part > 0) {
            if ($part % 2 === 1) {
                $carry += $remainder;
                $result += $share + intdiv($carry, $whole);
                $carry %= $whole;
            }
            $part = intdiv($part, 2);
            $remainder *= 2;
            $share = $share * 2 + intdiv($remainder, $whole);
            $remainder %= $whole;
        }
        return $result;
    }

    public static function optionalCatalog(mixed $value, string $error): ?string {
        return $value === '' || $value === null ? null : self::decimal(self::minor($value, self::CATALOG_MAX)
            ?? throw new DomainException($error));
    }

    public static function positiveInteger(mixed $value, int $max): ?int {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$value)) {
            return null;
        }
        $number = (int)$value;
        return $number <= $max ? $number : null;
    }
}
