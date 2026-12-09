<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Support;

/**
 * `GET /shipments/{id}/barcode?format=pdf` returns the label as a base64 PDF
 * under an undocumented key. Accept a raw `%PDF` body, a JSON string, or a
 * base64 string at `data.barcode`, `data`, `barcode`, `pdf` or `content`
 * (with or without a `data:application/pdf;base64,` prefix). Only content
 * that decodes to a PDF counts as a label.
 */
final class LabelParser
{
    private const KEYS = ['barcode', 'pdf', 'content', 'label', 'file'];

    /**
     * @return string|null binary PDF
     */
    public static function parse(string $body): ?string
    {
        $trimmed = ltrim($body);

        if (str_starts_with($trimmed, '%PDF')) {
            return $trimmed;
        }

        $decoded = json_decode($body, true);

        foreach (self::candidates($decoded) as $candidate) {
            $pdf = self::decode($candidate);

            if ($pdf !== null) {
                return $pdf;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function candidates(mixed $decoded): array
    {
        if (is_string($decoded)) {
            return [$decoded];
        }

        if (!is_array($decoded)) {
            return [];
        }

        $candidates = [];
        $data = $decoded['data'] ?? null;

        if (is_array($data)) {
            foreach (self::KEYS as $key) {
                if (is_string($data[$key] ?? null)) {
                    $candidates[] = $data[$key];
                }
            }
        } elseif (is_string($data)) {
            $candidates[] = $data;
        }

        foreach (self::KEYS as $key) {
            if (is_string($decoded[$key] ?? null)) {
                $candidates[] = $decoded[$key];
            }
        }

        return $candidates;
    }

    private static function decode(string $value): ?string
    {
        $value = trim($value);

        if (str_starts_with($value, '%PDF')) {
            return $value;
        }

        $comma = strpos($value, ',');

        if (str_starts_with($value, 'data:') && $comma !== false) {
            $value = substr($value, $comma + 1);
        }

        $binary = base64_decode(preg_replace('/\s+/', '', $value) ?? '', true);

        return is_string($binary) && str_starts_with($binary, '%PDF') ? $binary : null;
    }
}
