<?php

declare(strict_types=1);

use Omniship\Kargonomi\Carrier;
use Omniship\Kargonomi\Message\CancelShipmentRequest;
use Omniship\Kargonomi\Message\ConfirmShippingPriceRequest;
use Omniship\Kargonomi\Message\CreateShipmentRequest;
use Omniship\Kargonomi\Message\GetBarcodeRequest;
use Omniship\Kargonomi\Message\GetCitiesRequest;
use Omniship\Kargonomi\Message\GetPriceComparisonRequest;
use Omniship\Kargonomi\Message\GetStatesRequest;
use Omniship\Kargonomi\Message\GetTrackingStatusRequest;
use Omniship\Kargonomi\Message\GetWarehousesRequest;
use Omniship\Kargonomi\Message\UpdateShipmentRequest;

use function Omniship\Kargonomi\Tests\createInMemoryCache;
use function Omniship\Kargonomi\Tests\createMockHttpClient;
use function Omniship\Kargonomi\Tests\createMockRequestFactory;
use function Omniship\Kargonomi\Tests\createMockStreamFactory;

beforeEach(function () {
    $this->carrier = new Carrier(
        createMockHttpClient(),
        createMockRequestFactory(),
        createMockStreamFactory(),
    );
    $this->carrier->initialize(['token' => 'secret-token']);
});

it('has the correct name', function () {
    expect($this->carrier->getName())->toBe('Kargonomi')
        ->and($this->carrier->getShortName())->toBe('Kargonomi');
});

it('uses the production URL whatever testMode says', function () {
    expect($this->carrier->getBaseUrl())->toBe('https://app.kargonomi.com.tr/api/v1');

    $this->carrier->setTestMode(true);

    expect($this->carrier->getBaseUrl())->toBe('https://app.kargonomi.com.tr/api/v1');
});

it('exposes sensible defaults', function () {
    $defaults = $this->carrier->getDefaultParameters();

    expect($defaults)->toBe([
        'token' => '',
        'warehouseId' => 0,
        'senderTaxNumber' => '11111111111',
        'shippingProviderId' => -1,
        'testMode' => false,
        'cache' => null,
    ]);
});

it('returns the right request class per method', function () {
    expect($this->carrier->createShipment())->toBeInstanceOf(CreateShipmentRequest::class)
        ->and($this->carrier->updateShipment())->toBeInstanceOf(UpdateShipmentRequest::class)
        ->and($this->carrier->getTrackingStatus())->toBeInstanceOf(GetTrackingStatusRequest::class)
        ->and($this->carrier->cancelShipment())->toBeInstanceOf(CancelShipmentRequest::class)
        ->and($this->carrier->getBarcode())->toBeInstanceOf(GetBarcodeRequest::class)
        ->and($this->carrier->getWarehouses())->toBeInstanceOf(GetWarehousesRequest::class)
        ->and($this->carrier->getPriceComparison())->toBeInstanceOf(GetPriceComparisonRequest::class)
        ->and($this->carrier->confirmShippingPrice())->toBeInstanceOf(ConfirmShippingPriceRequest::class)
        ->and($this->carrier->getStates())->toBeInstanceOf(GetStatesRequest::class)
        ->and($this->carrier->getCities())->toBeInstanceOf(GetCitiesRequest::class);
});

it('carries carrier parameters into requests, coercing strings from settings forms', function () {
    $cache = createInMemoryCache();
    $this->carrier->initialize([
        'token' => 'secret-token',
        'warehouseId' => '150008',
        'shippingProviderId' => '7',
        'cache' => $cache,
    ]);

    /** @var CreateShipmentRequest $request */
    $request = $this->carrier->createShipment();

    expect($request->getToken())->toBe('secret-token')
        ->and($request->getWarehouseId())->toBe(150008)
        ->and($request->getShippingProviderId())->toBe(7)
        ->and($request->getCache())->toBe($cache);
});
