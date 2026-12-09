<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Support;

use Omniship\Common\Enum\DimensionUnit;
use Omniship\Common\Enum\WeightUnit;
use Omniship\Common\Package;

/**
 * Builds Kargonomi's `packages` list: one `{desi, content, barcode}` entry per
 * physical parcel.
 */
final class Packages
{
    private const MIN_DESI = 0.1;

    /**
     * Desi for one parcel: the declared desi when given, otherwise the larger
     * of the weight (kg) and the volumetric desi (L × W × H / 3000, cm), never
     * below 0.1.
     */
    public static function desi(Package $package): float
    {
        if ($package->desi !== null && $package->desi > 0) {
            return max(self::MIN_DESI, round($package->desi, 2));
        }

        $weight = self::kilograms($package);
        $volumetric = 0.0;

        if (($package->length ?? 0) > 0 && ($package->width ?? 0) > 0 && ($package->height ?? 0) > 0) {
            $factor = self::centimetres($package->dimensionUnit);
            $volumetric = ($package->length * $factor) * ($package->width * $factor) * ($package->height * $factor) / 3000;
        }

        return max(self::MIN_DESI, round(max($weight, $volumetric), 2));
    }

    /**
     * Expands each package's quantity into separate parcels. Barcodes are the
     * reference itself for a single parcel and "{reference}-{n}" for several;
     * without a reference the key is left out.
     *
     * @param Package[] $packages
     * @return list<array<string, mixed>>
     */
    public static function build(array $packages, string $defaultContent, ?string $reference): array
    {
        $parcels = [];

        foreach ($packages as $package) {
            $content = trim((string) $package->description);
            $content = $content !== '' ? $content : $defaultContent;
            $desi = self::desi($package);

            for ($i = 0; $i < max(1, $package->quantity); $i++) {
                $parcels[] = ['desi' => $desi, 'content' => $content];
            }
        }

        if ($parcels === []) {
            $parcels[] = ['desi' => 1.0, 'content' => $defaultContent];
        }

        $reference = $reference !== null ? trim($reference) : '';

        if ($reference !== '') {
            $single = count($parcels) === 1;

            foreach ($parcels as $index => $parcel) {
                $parcels[$index]['barcode'] = $single ? $reference : $reference . '-' . ($index + 1);
            }
        }

        return $parcels;
    }

    private static function kilograms(Package $package): float
    {
        return match ($package->weightUnit) {
            WeightUnit::KILOGRAM => $package->weight,
            WeightUnit::GRAM => $package->weight / 1000,
            WeightUnit::POUND => $package->weight * 0.45359237,
            WeightUnit::OUNCE => $package->weight * 0.028349523125,
        };
    }

    private static function centimetres(DimensionUnit $unit): float
    {
        return match ($unit) {
            DimensionUnit::CENTIMETER => 1.0,
            DimensionUnit::INCH => 2.54,
        };
    }
}
