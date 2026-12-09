<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Support;

/**
 * Kargonomi's response envelopes are only partly documented. Lists arrive
 * under `data` (warehouses, verified) or bare (cities, verified); single
 * shipments may come under `data`, `shipment`, `data.shipment` or flat. These
 * helpers accept every shape so an upstream change cannot silently turn into
 * an empty id.
 */
final class Envelope
{
    /**
     * @return array<string, mixed>
     */
    public static function shipment(mixed $body): array
    {
        if (!is_array($body)) {
            return [];
        }

        foreach ([$body['data']['shipment'] ?? null, $body['shipment'] ?? null, $body['data'] ?? null] as $candidate) {
            if (is_array($candidate) && !array_is_list($candidate)) {
                /** @var array<string, mixed> $candidate */
                return $candidate;
            }
        }

        if (array_is_list($body)) {
            return [];
        }

        /** @var array<string, mixed> $body */
        return $body;
    }

    public static function shipmentId(mixed $body): ?string
    {
        $id = self::shipment($body)['id'] ?? null;

        if (is_int($id) || (is_string($id) && trim($id) !== '')) {
            return trim((string) $id);
        }

        return null;
    }

    /**
     * Rows of a list answer: under `$key`, `data.$key`, `data`, or top level.
     *
     * @return list<array<string, mixed>>
     */
    public static function list(mixed $body, ?string $key = null): array
    {
        if (!is_array($body)) {
            return [];
        }

        $candidates = [];

        if ($key !== null) {
            $candidates[] = $body[$key] ?? null;
            $candidates[] = is_array($body['data'] ?? null) ? ($body['data'][$key] ?? null) : null;
        }

        $candidates[] = $body['data'] ?? null;
        $candidates[] = $body;

        foreach ($candidates as $candidate) {
            if (!is_array($candidate) || !array_is_list($candidate)) {
                continue;
            }

            $rows = [];

            foreach ($candidate as $row) {
                if (is_array($row)) {
                    /** @var array<string, mixed> $row */
                    $rows[] = $row;
                }
            }

            return $rows;
        }

        return [];
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function string(array $row, string $key): ?string
    {
        $value = $row[$key] ?? null;

        if (is_int($value)) {
            return (string) $value;
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
