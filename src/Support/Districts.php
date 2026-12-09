<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Support;

/**
 * Matches an order's district (ilçe) against the rows of
 * `GET /cities/{stateId}`, whose ids are Kargonomi's own and can only be
 * found by name.
 */
final class Districts
{
    /**
     * Order of preference: the district itself, a district named after the
     * province (central districts in some datasets), then "Merkez", then
     * "{province} Merkez".
     *
     * @param iterable<mixed> $rows
     */
    public static function match(iterable $rows, ?string $district, string $provinceName): ?int
    {
        $candidates = array_values(array_unique(array_filter([
            Turkish::fold($district),
            Turkish::fold($provinceName),
            'merkez',
            Turkish::fold($provinceName . ' Merkez'),
        ], static fn (string $name): bool => $name !== '')));

        $byName = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $id = $row['id'] ?? null;
            $name = $row['name'] ?? null;

            if (!is_numeric($id) || !is_string($name)) {
                continue;
            }

            $byName[Turkish::fold($name)] ??= (int) $id;
        }

        foreach ($candidates as $candidate) {
            if (isset($byName[$candidate])) {
                return $byName[$candidate];
            }
        }

        return null;
    }
}
