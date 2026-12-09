<?php

declare(strict_types=1);

use Omniship\Kargonomi\Message\ConfirmShippingPriceRequest;
use Omniship\Kargonomi\Message\GetCitiesRequest;
use Omniship\Kargonomi\Message\GetCitiesResponse;
use Omniship\Kargonomi\Message\GetPriceComparisonRequest;
use Omniship\Kargonomi\Message\GetPriceComparisonResponse;
use Omniship\Kargonomi\Message\GetStatesRequest;
use Omniship\Kargonomi\Message\GetStatesResponse;
use Omniship\Kargonomi\Message\GetWarehousesRequest;
use Omniship\Kargonomi\Message\GetWarehousesResponse;
use Omniship\Kargonomi\Message\UpdateShipmentRequest;
use Omniship\Common\Address;
use Omniship\Common\Package;

use function Omniship\Kargonomi\Tests\createInMemoryCache;
use function Omniship\Kargonomi\Tests\kgBody;
use function Omniship\Kargonomi\Tests\kgConfirmed;
use function Omniship\Kargonomi\Tests\kgIstanbulCities;
use function Omniship\Kargonomi\Tests\kgJson;
use function Omniship\Kargonomi\Tests\kgOffers;
use function Omniship\Kargonomi\Tests\kgRequest;
use function Omniship\Kargonomi\Tests\kgWarehouses;

it('lists warehouses and shapes them for a dropdown', function () {
    $captured = [];

    /** @var GetWarehousesResponse $response */
    $response = kgRequest(GetWarehousesRequest::class, [kgWarehouses()], [], $captured)->send();

    expect((string) $captured[0]->getUri())->toBe('https://app.kargonomi.com.tr/api/v1/warehouses')
        ->and($response->isSuccessful())->toBeTrue()
        ->and($response->getWarehouses())->toHaveCount(2)
        ->and($response->getWarehouseOptions())->toBe([
            150007 => 'İkinci Depo — Esenyurt/İstanbul',
            150008 => 'Varsayılan Adres — Kestel/Bursa',
        ])
        ->and($response->getMainWarehouseId())->toBe(150008);
});

it('reports a bad token on the warehouse list', function () {
    /** @var GetWarehousesResponse $response */
    $response = kgRequest(GetWarehousesRequest::class, [kgJson(['message' => 'Unauthenticated.'], 401)], [])->send();

    expect($response->isSuccessful())->toBeFalse()
        ->and($response->getMessage())->toBe('Unauthenticated.')
        ->and($response->getWarehouseOptions())->toBe([]);
});

it('lists states keyed by plate code', function () {
    /** @var GetStatesResponse $response */
    $response = kgRequest(GetStatesRequest::class, [kgJson(['data' => [
        ['id' => 1, 'state_code' => '01', 'name' => 'Adana'],
        ['id' => 34, 'state_code' => '34', 'name' => 'İstanbul'],
    ]])], [])->send();

    expect($response->getStates())->toHaveCount(2)
        ->and($response->getStateOptions())->toBe([1 => 'Adana', 34 => 'İstanbul']);
});

it('lists the districts of a province, through the cache', function () {
    $cache = createInMemoryCache();
    $captured = [];

    /** @var GetCitiesResponse $response */
    $response = kgRequest(GetCitiesRequest::class, [kgIstanbulCities()], ['stateId' => 34, 'cache' => $cache], $captured)
        ->send();

    expect((string) $captured[0]->getUri())->toBe('https://app.kargonomi.com.tr/api/v1/cities/34')
        ->and($response->getCityOptions())->toBe([401 => 'Kadıköy', 402 => 'Üsküdar', 403 => 'Şişli', 404 => 'Çekmeköy'])
        ->and($response->findCityId('USKUDAR'))->toBe(402);

    $again = [];

    /** @var GetCitiesResponse $cached */
    $cached = kgRequest(GetCitiesRequest::class, [kgJson([], 500)], ['stateId' => 34, 'cache' => $cache], $again)->send();

    expect($again)->toBeEmpty()
        ->and($cached->isSuccessful())->toBeTrue()
        ->and($cached->getCities())->toHaveCount(4);
});

it('compares prices for a shipment', function () {
    $captured = [];

    /** @var GetPriceComparisonResponse $response */
    $response = kgRequest(GetPriceComparisonRequest::class, [kgOffers()], ['shipmentId' => '98765'], $captured)->send();

    expect((string) $captured[0]->getUri())->toBe('https://app.kargonomi.com.tr/api/v1/shipment-price-comparison/98765')
        ->and($response->getOffers())->toHaveCount(4)
        ->and($response->getOffers()[2])->toBe([
            'id' => 7,
            'name' => 'Sürat Kargo',
            'slug' => 'surat',
            'price' => '22.67 + KDV',
            'amount' => 22.67,
        ])
        ->and($response->getCheapestOffer()['id'] ?? null)->toBe(7);
});

it('confirms a provider explicitly', function () {
    $captured = [];
    $response = kgRequest(ConfirmShippingPriceRequest::class, [kgConfirmed()], [
        'shipmentId' => '98765',
        'shippingProviderId' => 3,
    ], $captured)->send();

    expect((string) $captured[0]->getBody())->toBe('shipment_id=98765&shipping_provider_id=3')
        ->and($response->isSuccessful())->toBeTrue();
});

it('refuses to confirm the automatic pseudo-provider', function () {
    expect(fn () => kgRequest(ConfirmShippingPriceRequest::class, [], [
        'shipmentId' => '98765',
        'shippingProviderId' => -1,
    ])->getData())->toThrow(\Omniship\Common\Exception\InvalidRequestException::class);
});

it('patches a draft with the same payload', function () {
    $captured = [];
    $response = kgRequest(UpdateShipmentRequest::class, [kgWarehouses(), kgIstanbulCities(), kgJson(['data' => ['id' => 98765]])], [
        'shipmentId' => '98765',
        'warehouseId' => 150008,
        'shipTo' => new Address(name: 'Ayşe Yılmaz', street1: 'Örnek Mah. 5. Sok. No:3', city: 'İstanbul', district: 'Üsküdar', phone: '05321234567'),
        'packages' => [new Package(weight: 1.0)],
    ], $captured)->send();

    expect($captured[2]->getMethod())->toBe('PATCH')
        ->and((string) $captured[2]->getUri())->toBe('https://app.kargonomi.com.tr/api/v1/shipments/98765')
        ->and(kgBody($captured[2])['shipment']['buyer_city_id'])->toBe(402)
        ->and($response->isSuccessful())->toBeTrue();
});
