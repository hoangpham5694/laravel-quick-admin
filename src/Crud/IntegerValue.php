<?php

namespace HoangPhamDev\LaravelQuickAdmin\Crud;

final class IntegerValue
{
    private const LIMITS = [
        8 => ['128', '127', '255'],
        16 => ['32768', '32767', '65535'],
        24 => ['8388608', '8388607', '16777215'],
        32 => ['2147483648', '2147483647', '4294967295'],
        64 => ['9223372036854775808', '9223372036854775807', '18446744073709551615'],
    ];

    public static function valid(mixed $value, int $bits, bool $unsigned): bool
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/\A(-?)(0|[1-9][0-9]*)\z/', (string) $value, $parts)) {
            return false;
        }

        [$negative, $positive, $unsignedMax] = self::LIMITS[$bits];
        if ($parts[1] === '-' && $unsigned) {
            return false;
        }
        $max = $unsigned ? $unsignedMax : ($parts[1] === '-' ? $negative : $positive);
        $digits = $parts[2];

        return strlen($digits) < strlen($max) || (strlen($digits) === strlen($max) && strcmp($digits, $max) <= 0);
    }
}
