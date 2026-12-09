<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Support;

/**
 * Turkish-insensitive name comparison. Order data spells provinces and
 * districts every way imaginable ("İSTANBUL", "istanbul", "Istanbul",
 * "Kadikoy"); Kargonomi only knows its own spelling, so both sides are folded
 * to lowercase ASCII before comparing.
 */
final class Turkish
{
    private const MAP = [
        'İ' => 'i', 'I' => 'i', 'ı' => 'i', 'i̇' => 'i',
        'Ğ' => 'g', 'ğ' => 'g',
        'Ü' => 'u', 'ü' => 'u', 'Û' => 'u', 'û' => 'u',
        'Ş' => 's', 'ş' => 's',
        'Ö' => 'o', 'ö' => 'o',
        'Ç' => 'c', 'ç' => 'c',
        'Â' => 'a', 'â' => 'a',
        'Î' => 'i', 'î' => 'i',
    ];

    public static function fold(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $folded = strtolower(strtr($value, self::MAP));
        $folded = preg_replace('/[^a-z0-9]+/', ' ', $folded) ?? '';

        return trim($folded);
    }

    public static function same(?string $left, ?string $right): bool
    {
        $left = self::fold($left);

        return $left !== '' && $left === self::fold($right);
    }
}
