<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Support;

/**
 * Kargonomi wants `buyer_phone` as exactly ten digits ("5321234567"): no
 * country code, no trunk zero. Anything that does not reduce to ten digits is
 * passed on as digits so the API's own validation explains the problem.
 */
final class Phone
{
    public static function normalize(?string $phone): string
    {
        if ($phone === null) {
            return '';
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (strlen($digits) === 12 && str_starts_with($digits, '90')) {
            return substr($digits, 2);
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return substr($digits, 1);
        }

        return $digits;
    }
}
