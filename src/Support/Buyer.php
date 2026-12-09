<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Support;

/**
 * Normalises recipient fields to Kargonomi's validation rules:
 * `buyer_name` 5–255 characters and at least two words,
 * `buyer_address` 10–512 characters.
 */
final class Buyer
{
    private const NAME_MIN = 5;
    private const NAME_MAX = 255;
    private const ADDRESS_MIN = 10;
    private const ADDRESS_MAX = 512;

    /**
     * A single-word name is repeated ("Ayşe" → "Ayşe Ayşe") until it has two
     * words and the minimum length.
     */
    public static function name(?string $name): string
    {
        $name = self::squash($name);

        if ($name === '') {
            return '';
        }

        $words = explode(' ', $name);
        $result = $name;

        if (count($words) < 2) {
            $result = $name . ' ' . $name;
        }

        while (mb_strlen($result) < self::NAME_MIN) {
            $result .= ' ' . $name;
        }

        return mb_substr($result, 0, self::NAME_MAX);
    }

    /**
     * Joins the street lines; a short address is padded with the district
     * and city so it reaches the 10 character minimum.
     */
    public static function address(?string $street1, ?string $street2, ?string $district, ?string $city): string
    {
        $address = self::squash(implode(' ', array_filter([$street1, $street2], 'is_string')));

        if (mb_strlen($address) < self::ADDRESS_MIN) {
            $address = self::squash(implode(' ', array_filter([$address, $district, $city], 'is_string')));
        }

        return mb_substr($address, 0, self::ADDRESS_MAX);
    }

    private static function squash(?string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
    }
}
