<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Tests;

use Omniship\Common\Message\RequestInterface as OmnishipRequest;
use Psr\Http\Message\RequestInterface;

/**
 * JSON fixtures shaped after the verified Kargonomi answers (warehouses,
 * states, cities, 404) and the documented ones (create, price comparison,
 * confirm, tracking). Each helper returns one entry for
 * createSequencedMockHttpClient().
 */

/**
 * @param mixed $body
 * @return array{body: string, status: int}
 */
function kgJson(mixed $body, int $status = 200): array
{
    return [
        'body' => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        'status' => $status,
    ];
}

/**
 * @return array{body: string, status: int}
 */
function kgWarehouses(): array
{
    return kgJson(['data' => [
        [
            'id' => 150007,
            'name' => 'İkinci Depo',
            'is_main' => 0,
            'contact_name' => 'Depo Sorumlusu',
            'contact_phone' => '5321112233',
            'state' => 'İstanbul',
            'city' => 'Esenyurt',
            'address' => 'Sanayi Mah. 1. Cad. No:5',
            'tax_number' => '1234567890',
        ],
        [
            'id' => 150008,
            'name' => 'Varsayılan Adres',
            'is_main' => 1,
            'contact_name' => 'Ana Depo',
            'contact_phone' => '5324445566',
            'state' => 'Bursa',
            'city' => 'Kestel',
            'address' => 'Ahmet Vefik Paşa Mah. No:10',
            'tax_number' => '12345678901',
        ],
    ]]);
}

/**
 * Districts of İstanbul (state 34) with Kargonomi's own ids.
 *
 * @return array{body: string, status: int}
 */
function kgIstanbulCities(): array
{
    return kgJson([
        ['id' => 401, 'state_id' => 34, 'name' => 'Kadıköy'],
        ['id' => 402, 'state_id' => 34, 'name' => 'Üsküdar'],
        ['id' => 403, 'state_id' => 34, 'name' => 'Şişli'],
        ['id' => 404, 'state_id' => 34, 'name' => 'Çekmeköy'],
    ]);
}

/**
 * @param mixed $id
 * @return array{body: string, status: int}
 */
function kgCreated(mixed $id = 98765): array
{
    return kgJson(['data' => ['id' => $id, 'status' => 'draft']], 201);
}

/**
 * @return array{body: string, status: int}
 */
function kgOffers(): array
{
    return kgJson(['shipping_provider_with_price' => [
        ['id' => -1, 'name' => 'Otomatik', 'slug' => 'auto', 'price' => '19.99 + KDV'],
        ['id' => 3, 'name' => 'Yurtiçi Kargo', 'slug' => 'yurtici', 'price' => '31.50 + KDV'],
        ['id' => 7, 'name' => 'Sürat Kargo', 'slug' => 'surat', 'price' => '22.67 + KDV'],
        ['id' => 9, 'name' => 'PTT Kargo', 'slug' => 'ptt', 'price' => 'Hizmet Dışı Bölge'],
    ]]);
}

/**
 * @return array{body: string, status: int}
 */
function kgConfirmed(): array
{
    return kgJson(['message' => 'Kargo firması seçildi.']);
}

/**
 * @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function kgShipmentRow(array $overrides = []): array
{
    return array_merge([
        'id' => 98765,
        'status' => 'webservice_shipment_started',
        'shipping_webservice_tracking_code' => 'YK123456789',
        'shipping_webservice_barcode' => '7340012345678',
        'shipping_provider_name' => 'Sürat Kargo',
        'shipping_provider_slug' => 'surat',
        'updated_at' => '2026-12-09T10:15:00.000000Z',
    ], $overrides);
}

function kgPdf(): string
{
    return "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
}

/**
 * Decoded JSON body of a captured PSR request.
 *
 * @return array<string, mixed>
 */
function kgBody(RequestInterface $request): array
{
    $decoded = json_decode((string) $request->getBody(), true);

    return is_array($decoded) ? $decoded : [];
}

/**
 * @template T of OmnishipRequest
 * @param class-string<T>      $class
 * @param list<array{body: string, status: int}> $responses
 * @param list<RequestInterface> $captured
 * @param array<string, mixed> $params
 * @return T
 */
function kgRequest(string $class, array $responses, array $params, array &$captured = []): OmnishipRequest
{
    $request = new $class(
        createSequencedMockHttpClient($responses, $captured),
        createMockRequestFactory(),
        createMockStreamFactory(),
    );
    $request->initialize(array_merge(['token' => 'secret-token'], $params));

    return $request;
}
