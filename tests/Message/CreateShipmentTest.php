<?php

declare(strict_types=1);

use Omniship\Common\Address;
use Omniship\Common\Enum\LabelFormat;
use Omniship\Common\Exception\InvalidRequestException;
use Omniship\Common\Package;
use Omniship\Kargonomi\Message\CreateShipmentRequest;
use Omniship\Kargonomi\Message\CreateShipmentResponse;

use function Omniship\Kargonomi\Tests\createInMemoryCache;
use function Omniship\Kargonomi\Tests\kgBody;
use function Omniship\Kargonomi\Tests\kgConfirmed;
use function Omniship\Kargonomi\Tests\kgCreated;
use function Omniship\Kargonomi\Tests\kgIstanbulCities;
use function Omniship\Kargonomi\Tests\kgJson;
use function Omniship\Kargonomi\Tests\kgOffers;
use function Omniship\Kargonomi\Tests\kgPdf;
use function Omniship\Kargonomi\Tests\kgRequest;
use function Omniship\Kargonomi\Tests\kgWarehouses;

const KG_BASE = 'https://app.kargonomi.com.tr/api/v1';

/**
 * @param array<string, mixed> $extra
 * @return array<string, mixed>
 */
function kgShipmentParams(array $extra = []): array
{
    return array_merge([
        'warehouseId' => 150008,
        'shippingProviderId' => -1,
        'invoiceNumber' => 'ORD1001',
        'description' => 'Kitap x1',
        'shipTo' => new Address(
            name: 'Ayşe Yılmaz',
            street1: 'Örnek Mah. 5. Sok. No:3',
            street2: 'Daire 7',
            city: 'İSTANBUL',
            district: 'KADIKÖY',
            country: 'TR',
            phone: '+90 532 123 45 67',
            email: 'ayse@example.com',
        ),
        'packages' => [new Package(weight: 1.2, desi: 2.5)],
    ], $extra);
}

/**
 * @param list<array{body: string, status: int}> $responses
 * @param array<string, mixed> $params
 * @param list<\Psr\Http\Message\RequestInterface> $captured
 */
function kgCreate(array $responses, array $params, array &$captured = []): CreateShipmentResponse
{
    // The warehouse list is always read first, for the sender's tax number;
    // with a configured warehouse that call is left out of $captured.
    $configured = (int) ($params['warehouseId'] ?? 0) > 0 && !($params['cashOnDelivery'] ?? false);

    if ($configured) {
        array_unshift($responses, kgWarehouses());
    }

    $request = kgRequest(CreateShipmentRequest::class, $responses, $params, $captured);

    /** @var CreateShipmentResponse $response */
    $response = $request->send();

    if ($configured && $captured !== [] && str_ends_with((string) $captured[0]->getUri(), '/warehouses')) {
        array_shift($captured);
    }

    return $response;
}

it('books in one call: create, compare, confirm the cheapest, fetch the label', function () {
    $captured = [];
    $response = kgCreate([
        kgIstanbulCities(),
        kgCreated(98765),
        kgOffers(),
        kgConfirmed(),
        ['body' => kgPdf(), 'status' => 200],
    ], kgShipmentParams(), $captured);

    expect($captured)->toHaveCount(5)
        ->and($captured[0]->getMethod())->toBe('GET')
        ->and((string) $captured[0]->getUri())->toBe(KG_BASE . '/cities/34')
        ->and($captured[1]->getMethod())->toBe('POST')
        ->and((string) $captured[1]->getUri())->toBe(KG_BASE . '/shipments')
        ->and($captured[2]->getMethod())->toBe('GET')
        ->and((string) $captured[2]->getUri())->toBe(KG_BASE . '/shipment-price-comparison/98765')
        ->and($captured[3]->getMethod())->toBe('POST')
        ->and((string) $captured[3]->getUri())->toBe(KG_BASE . '/confirm-shipping-price')
        ->and((string) $captured[3]->getBody())->toBe('shipment_id=98765&shipping_provider_id=7')
        ->and($captured[3]->getHeaderLine('Content-Type'))->toBe('application/x-www-form-urlencoded')
        ->and((string) $captured[4]->getUri())->toBe(KG_BASE . '/shipments/98765/barcode?format=pdf');

    foreach ($captured as $sent) {
        expect($sent->getHeaderLine('Authorization'))->toBe('Bearer secret-token')
            ->and($sent->getHeaderLine('Accept'))->toBe('application/json');
    }

    expect($response->isSuccessful())->toBeTrue()
        ->and($response->getShipmentId())->toBe('98765')
        ->and($response->getTrackingNumber())->toBe('98765')
        ->and($response->getShippingProviderId())->toBe(7)
        ->and($response->getShippingProviderName())->toBe('Sürat Kargo')
        ->and($response->getShippingPrice())->toBe('22.67 + KDV')
        ->and($response->getTotalCharge())->toBe(22.67)
        ->and($response->getCurrency())->toBe('TRY')
        ->and($response->getOffers())->toHaveCount(4)
        ->and($response->getCode())->toBe('200');

    $label = $response->getLabel();

    expect($label)->not->toBeNull()
        ->and($label?->content)->toBe(kgPdf())
        ->and($label?->format)->toBe(LabelFormat::PDF)
        ->and($label?->trackingNumber)->toBe('98765')
        ->and($label?->shipmentId)->toBe('98765');
});

it('sends the normalised shipment payload', function () {
    $captured = [];
    kgCreate([kgIstanbulCities(), kgCreated(), kgOffers(), kgConfirmed(), kgJson([], 404)], kgShipmentParams([
        'shipTo' => new Address(
            name: 'Cem',
            street1: 'No:3',
            city: 'istanbul',
            district: 'şişli',
            phone: '0532 123 45 67',
        ),
        'packages' => [
            new Package(weight: 2.0, length: 30, width: 20, height: 20, quantity: 2),
        ],
    ]), $captured);

    expect(kgBody($captured[1]))->toBe(['shipment' => [
        'warehouse_id' => 150008,
        'buyer_name' => 'Cem Cem',
        'buyer_phone' => '5321234567',
        'buyer_address' => 'No:3 şişli istanbul',
        'buyer_state_id' => 34,
        'buyer_city_id' => 403,
        'packages' => [
            ['desi' => 4, 'content' => 'Kitap x1', 'barcode' => 'ORD1001-1'],
            ['desi' => 4, 'content' => 'Kitap x1', 'barcode' => 'ORD1001-2'],
        ],
    ]]);
});

it('includes the buyer e-mail when present and prefers referenceId for barcodes', function () {
    $request = kgRequest(CreateShipmentRequest::class, [kgWarehouses(), kgIstanbulCities()], kgShipmentParams([
        'referenceId' => 'OMN-77',
    ]));

    $shipment = $request->getData()['shipment'];

    expect($shipment['buyer_email'])->toBe('ayse@example.com')
        ->and($shipment['buyer_name'])->toBe('Ayşe Yılmaz')
        ->and($shipment['buyer_address'])->toBe('Örnek Mah. 5. Sok. No:3 Daire 7')
        ->and($shipment['buyer_city_id'])->toBe(401)
        ->and($shipment['packages'])->toBe([['desi' => 2.5, 'content' => 'Kitap x1', 'barcode' => 'OMN-77']]);
});

it('looks up the main warehouse when warehouseId is 0', function () {
    $captured = [];
    $request = kgRequest(CreateShipmentRequest::class, [kgWarehouses(), kgIstanbulCities()], kgShipmentParams([
        'warehouseId' => 0,
    ]), $captured);

    expect($request->getData()['shipment']['warehouse_id'])->toBe(150008)
        ->and((string) $captured[0]->getUri())->toBe(KG_BASE . '/warehouses');
});

it('takes the first warehouse when none is marked main', function () {
    $request = kgRequest(CreateShipmentRequest::class, [
        kgJson(['data' => [['id' => 5, 'name' => 'A', 'is_main' => 0], ['id' => 6, 'name' => 'B', 'is_main' => 0]]]),
        kgIstanbulCities(),
    ], kgShipmentParams(['warehouseId' => 0]));

    expect($request->getData()['shipment']['warehouse_id'])->toBe(5);
});

it('fails clearly when the account has no warehouse', function () {
    $response = kgCreate([kgJson(['data' => []])], kgShipmentParams(['warehouseId' => 0]));

    expect($response->isSuccessful())->toBeFalse()
        ->and($response->getShipmentId())->toBeNull()
        ->and($response->getMessage())->toContain('gönderici adresi');
});

it('caches the district list per province for a day', function () {
    $cache = createInMemoryCache();
    $first = [];
    $second = [];

    kgRequest(CreateShipmentRequest::class, [kgWarehouses(), kgIstanbulCities()], kgShipmentParams(['cache' => $cache]), $first)
        ->getData();
    kgRequest(CreateShipmentRequest::class, [kgWarehouses(), kgJson([], 500)], kgShipmentParams(['cache' => $cache]), $second)
        ->getData();

    expect($first)->toHaveCount(2)
        ->and($second)->toHaveCount(1)
        ->and($cache->get('omniship_kargonomi_cities_34'))->toBeArray();
});

it('falls back to Merkez for central districts', function () {
    $request = kgRequest(CreateShipmentRequest::class, [kgWarehouses(), 
        kgJson(['data' => [['id' => 700, 'state_id' => 14, 'name' => 'Merkez'], ['id' => 701, 'state_id' => 14, 'name' => 'Mudurnu']]]),
    ], kgShipmentParams([
        'shipTo' => new Address(name: 'Ali Veli', street1: 'Cumhuriyet Cad. No:1', city: 'Bolu', district: 'Bolu Merkez', phone: '5321234567'),
    ]));

    $shipment = $request->getData()['shipment'];

    expect($shipment['buyer_state_id'])->toBe(14)
        ->and($shipment['buyer_city_id'])->toBe(700);
});

it('fails clearly when the district cannot be matched', function () {
    $captured = [];
    $response = kgCreate([kgIstanbulCities()], kgShipmentParams([
        'shipTo' => new Address(name: 'Ali Veli', street1: 'Cumhuriyet Cad. No:1', city: 'İstanbul', district: 'Bağcılar', phone: '5321234567'),
    ]), $captured);

    expect($response->isSuccessful())->toBeFalse()
        ->and($response->getMessage())->toContain('Bağcılar')
        ->and($captured)->toHaveCount(1);
});

it('fails clearly when the province cannot be matched', function () {
    $captured = [];
    $response = kgCreate([], kgShipmentParams([
        'shipTo' => new Address(name: 'Ali Veli', street1: 'Cumhuriyet Cad. No:1', city: 'Atlantis', district: 'X', phone: '5321234567'),
    ]), $captured);

    expect($response->isSuccessful())->toBeFalse()
        ->and($response->getMessage())->toContain('Atlantis')
        ->and($captured)->toBeEmpty();
});

it('refuses cash on delivery without calling the API', function () {
    $captured = [];
    $response = kgCreate([], kgShipmentParams(['cashOnDelivery' => true, 'codAmount' => 150.0]), $captured);

    expect($captured)->toBeEmpty()
        ->and($response->isSuccessful())->toBeFalse()
        ->and($response->getMessage())->toBe('Kargonomi kapıda ödemeli gönderi desteklemiyor.')
        ->and($response->getShipmentId())->toBeNull()
        ->and($response->getTrackingNumber())->toBeNull()
        ->and($response->getLabel())->toBeNull();
});

it('accepts the string flag the host app may send for cash on delivery', function () {
    $response = kgCreate([], kgShipmentParams(['cashOnDelivery' => '1']));

    expect($response->isSuccessful())->toBeFalse()
        ->and($response->getMessage())->toBe('Kargonomi kapıda ödemeli gönderi desteklemiyor.');
});

it('surfaces the first validation error from create', function () {
    $captured = [];
    $response = kgCreate([
        kgIstanbulCities(),
        kgJson([
            'message' => 'The shipment.buyer phone field must be 10 digits. (and 1 more error)',
            'errors' => [
                'shipment.buyer_phone' => ['Alıcı telefonu 10 haneli olmalıdır.'],
                'shipment.buyer_name' => ['Alıcı adı en az iki kelime olmalıdır.'],
            ],
        ], 422),
    ], kgShipmentParams(), $captured);

    expect($captured)->toHaveCount(2)
        ->and($response->isSuccessful())->toBeFalse()
        ->and($response->getMessage())->toBe('Alıcı telefonu 10 haneli olmalıdır.')
        ->and($response->getCode())->toBe('422')
        ->and($response->getShipmentId())->toBeNull();
});

it('fails when the create answer carries no shipment id', function () {
    $response = kgCreate([kgIstanbulCities(), kgJson(['message' => 'ok'])], kgShipmentParams());

    expect($response->isSuccessful())->toBeFalse()
        ->and($response->getMessage())->toContain('gönderi numarası');
});

it('fails with the reasons when no carrier offers a price', function () {
    $captured = [];
    $response = kgCreate([
        kgIstanbulCities(),
        kgCreated(98765),
        kgJson(['data' => [
            ['id' => -1, 'name' => 'Otomatik', 'slug' => 'auto', 'price' => 'Hizmet Dışı Bölge'],
            ['id' => 9, 'name' => 'PTT Kargo', 'slug' => 'ptt', 'price' => 'Hizmet Dışı Bölge'],
            ['id' => 3, 'name' => 'Yurtiçi Kargo', 'slug' => 'yurtici', 'price' => 'Desi limiti aşıldı'],
        ]]),
    ], kgShipmentParams(), $captured);

    expect($captured)->toHaveCount(3)
        ->and($response->isSuccessful())->toBeFalse()
        ->and($response->getMessage())->toBe(
            'Bu adrese teklif veren kargo firması yok (PTT Kargo: Hizmet Dışı Bölge; Yurtiçi Kargo: Desi limiti aşıldı).',
        )
        // The draft exists on Kargonomi; keep its id visible.
        ->and($response->getShipmentId())->toBe('98765');
});

it('confirms the configured provider when it has a price', function () {
    $captured = [];
    $response = kgCreate(
        [kgIstanbulCities(), kgCreated(98765), kgOffers(), kgConfirmed(), kgJson([], 404)],
        kgShipmentParams(['shippingProviderId' => 3]),
        $captured,
    );

    expect((string) $captured[3]->getBody())->toBe('shipment_id=98765&shipping_provider_id=3')
        ->and($response->isSuccessful())->toBeTrue()
        ->and($response->getShippingProviderName())->toBe('Yurtiçi Kargo')
        ->and($response->getTotalCharge())->toBe(31.5);
});

it('fails when the configured provider has no price for the address', function () {
    $response = kgCreate(
        [kgIstanbulCities(), kgCreated(98765), kgOffers()],
        kgShipmentParams(['shippingProviderId' => 9]),
    );

    expect($response->isSuccessful())->toBeFalse()
        ->and($response->getMessage())->toBe('PTT Kargo bu adrese teklif vermiyor: Hizmet Dışı Bölge');
});

it('fails when the configured provider is not offered at all', function () {
    $response = kgCreate(
        [kgIstanbulCities(), kgCreated(98765), kgOffers()],
        kgShipmentParams(['shippingProviderId' => 42]),
    );

    expect($response->isSuccessful())->toBeFalse()
        ->and($response->getMessage())->toContain('42');
});

it('surfaces a confirm failure such as an empty balance', function () {
    $response = kgCreate([
        kgIstanbulCities(),
        kgCreated(98765),
        kgOffers(),
        kgJson(['message' => 'Bakiyeniz yetersiz.'], 422),
    ], kgShipmentParams());

    expect($response->isSuccessful())->toBeFalse()
        ->and($response->getMessage())->toBe('Bakiyeniz yetersiz.')
        ->and($response->getCode())->toBe('422')
        ->and($response->getShipmentId())->toBe('98765');
});

it('still succeeds when the label is not ready yet', function () {
    $response = kgCreate([
        kgIstanbulCities(),
        kgCreated(98765),
        kgOffers(),
        kgConfirmed(),
        kgJson(['message' => 'Barkod henüz oluşturulmadı.'], 422),
    ], kgShipmentParams());

    expect($response->isSuccessful())->toBeTrue()
        ->and($response->getTrackingNumber())->toBe('98765')
        ->and($response->getLabel())->toBeNull();
});

it('still succeeds when the label call returns a non-JSON error page', function () {
    $response = kgCreate([
        kgIstanbulCities(),
        kgCreated(98765),
        kgOffers(),
        kgConfirmed(),
        ['body' => '<html>502 Bad Gateway</html>', 'status' => 502],
    ], kgShipmentParams());

    expect($response->isSuccessful())->toBeTrue()
        ->and($response->getLabel())->toBeNull();
});

it('reads the carrier barcode from the confirm answer when present', function () {
    $response = kgCreate([
        kgIstanbulCities(),
        kgCreated(98765),
        kgOffers(),
        kgJson(['data' => ['id' => 98765, 'shipping_webservice_barcode' => '7340012345678']]),
        kgJson([], 404),
    ], kgShipmentParams());

    expect($response->getBarcode())->toBe('7340012345678')
        ->and($response->getTrackingNumber())->toBe('98765');
});

it('requires a token and a recipient', function () {
    $request = kgRequest(CreateShipmentRequest::class, [], ['token' => '', 'shipTo' => null]);

    expect(fn () => $request->getData())->toThrow(InvalidRequestException::class);
});

it('sends a fallback sender tax number when the warehouse has a 10-digit VKN', function () {
    $request = kgRequest(CreateShipmentRequest::class, [kgWarehouses(), kgIstanbulCities()], kgShipmentParams([
        'warehouseId' => 150007,
    ]));

    expect($request->getData()['shipment']['sender_tax_number'])->toBe('11111111111');
});

it('leaves an 11-digit warehouse tax number to Kargonomi', function () {
    $request = kgRequest(CreateShipmentRequest::class, [kgWarehouses(), kgIstanbulCities()], kgShipmentParams());

    expect($request->getData()['shipment'])->not->toHaveKey('sender_tax_number');
});

it('takes the configured fallback tax number', function () {
    $request = kgRequest(CreateShipmentRequest::class, [kgWarehouses(), kgIstanbulCities()], kgShipmentParams([
        'warehouseId' => 150007,
        'senderTaxNumber' => '22222222222',
    ]));

    expect($request->getData()['shipment']['sender_tax_number'])->toBe('22222222222');
});
