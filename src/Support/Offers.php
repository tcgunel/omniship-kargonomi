<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Support;

/**
 * Reads `GET /shipment-price-comparison/{id}`. Each offer is
 * `{id, name, slug, price}`; `price` is display text such as "22.67 + KDV"
 * (VAT excluded) or a refusal such as "Hizmet Dışı Bölge". Id -1 is the
 * "Otomatik" pseudo-provider.
 *
 * @phpstan-type Offer array{id: int, name: string, slug: ?string, price: string, amount: ?float}
 */
final class Offers
{
    public const AUTOMATIC_ID = -1;

    /**
     * The envelope is undocumented: accept the list under
     * `shipping_provider_with_price`, `data` (or `data.shipping_provider_with_price`)
     * or as the top-level array.
     *
     * @return list<Offer>
     */
    public static function normalize(mixed $body): array
    {
        $offers = [];

        foreach (Envelope::list($body, 'shipping_provider_with_price') as $row) {
            $id = $row['id'] ?? null;

            if (!is_numeric($id)) {
                continue;
            }

            $price = $row['price'] ?? null;
            $priceText = is_scalar($price) ? trim((string) $price) : '';
            $name = $row['name'] ?? null;
            $slug = $row['slug'] ?? null;

            $offers[] = [
                'id' => (int) $id,
                'name' => is_string($name) && $name !== '' ? $name : (string) $id,
                'slug' => is_string($slug) && $slug !== '' ? $slug : null,
                'price' => $priceText,
                'amount' => self::parsePrice($price),
            ];
        }

        return $offers;
    }

    /**
     * "22.67 + KDV" → 22.67, "1.234,50" → 1234.5; null when the text carries
     * no number (an unserved area).
     */
    public static function parsePrice(mixed $price): ?float
    {
        if (is_int($price) || is_float($price)) {
            return (float) $price;
        }

        if (!is_string($price) || preg_match('/\d[\d.,]*/', $price, $match) !== 1) {
            return null;
        }

        $number = rtrim($match[0], '.,');
        $lastComma = strrpos($number, ',');
        $lastDot = strrpos($number, '.');

        if ($lastComma !== false && ($lastDot === false || $lastComma > $lastDot)) {
            // Turkish style: dots group thousands, the comma is the decimal mark.
            $number = str_replace(['.', ','], ['', '.'], $number);
        } else {
            $number = str_replace(',', '', $number);
        }

        return is_numeric($number) ? (float) $number : null;
    }

    /**
     * Cheapest real provider with a numeric price.
     *
     * @param list<Offer> $offers
     * @return Offer|null
     */
    public static function cheapest(array $offers): ?array
    {
        $best = null;

        foreach ($offers as $offer) {
            if ($offer['id'] === self::AUTOMATIC_ID || $offer['amount'] === null) {
                continue;
            }

            if ($best === null || $offer['amount'] < $best['amount']) {
                $best = $offer;
            }
        }

        return $best;
    }

    /**
     * @param list<Offer> $offers
     * @return Offer|null
     */
    public static function find(array $offers, int $id): ?array
    {
        foreach ($offers as $offer) {
            if ($offer['id'] === $id) {
                return $offer;
            }
        }

        return null;
    }

    /**
     * "PTT Kargo: Hizmet Dışı Bölge; Yurtiçi Kargo: Desi limiti aşıldı" —
     * why each real provider declined.
     *
     * @param list<Offer> $offers
     */
    public static function describeRefusals(array $offers): string
    {
        $parts = [];

        foreach ($offers as $offer) {
            if ($offer['id'] === self::AUTOMATIC_ID) {
                continue;
            }

            $parts[] = $offer['price'] !== '' ? $offer['name'] . ': ' . $offer['price'] : $offer['name'];
        }

        return implode('; ', $parts);
    }
}
