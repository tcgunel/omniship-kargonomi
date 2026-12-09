<?php

declare(strict_types=1);

namespace Omniship\Kargonomi;

use Omniship\Common\AbstractHttpCarrier;
use Omniship\Common\Message\RequestInterface;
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
use Omniship\Kargonomi\Message\AbstractKargonomiRequest;

/**
 * Kargonomi (app.kargonomi.com.tr) carrier driver.
 *
 * Kargonomi is a shipping aggregator: a shipment is created as a draft, the
 * providers (Yurtiçi, Sürat, PTT, ...) quote a price for it, and confirming
 * one books it against the merchant's prepaid Kargonomi balance.
 * createShipment() runs the whole sequence, picking the cheapest offer when
 * `shippingProviderId` is -1.
 *
 * Authentication is a static API token sent as a Bearer header. There is no
 * sandbox: `testMode` is accepted but changes nothing.
 */
class Carrier extends AbstractHttpCarrier
{
    public function getName(): string
    {
        return 'Kargonomi';
    }

    public function getShortName(): string
    {
        return 'Kargonomi';
    }

    /**
     * @return array<string, mixed>
     */
    public function getDefaultParameters(): array
    {
        return [
            'token' => '',
            // Sender warehouse id; 0 = the account's main warehouse.
            'warehouseId' => 0,
            'senderTaxNumber' => '11111111111',
            // Provider to book; -1 = the cheapest priced offer.
            'shippingProviderId' => -1,
            // No sandbox exists; kept for interface compatibility only.
            'testMode' => false,
            // Optional PSR-16 cache for the per-province district lists.
            'cache' => null,
        ];
    }

    /**
     * Create, price, confirm and label a shipment in one send().
     *
     * @param array<string, mixed> $options
     */
    public function createShipment(array $options = []): RequestInterface
    {
        return $this->createRequest(CreateShipmentRequest::class, $options);
    }

    /**
     * Replace a draft's details (PATCH /shipments/{id}).
     *
     * @param array<string, mixed> $options
     */
    public function updateShipment(array $options = []): RequestInterface
    {
        return $this->createRequest(UpdateShipmentRequest::class, $options);
    }

    /**
     * Current status of a shipment (`shipmentId` or `trackingNumber`).
     *
     * @param array<string, mixed> $options
     */
    public function getTrackingStatus(array $options = []): RequestInterface
    {
        return $this->createRequest(GetTrackingStatusRequest::class, $options);
    }

    /**
     * Cancel a `ready` shipment within 36 hours.
     *
     * @param array<string, mixed> $options
     */
    public function cancelShipment(array $options = []): RequestInterface
    {
        return $this->createRequest(CancelShipmentRequest::class, $options);
    }

    /**
     * The PDF label of a booked shipment.
     *
     * @param array<string, mixed> $options
     */
    public function getBarcode(array $options = []): RequestInterface
    {
        return $this->createRequest(GetBarcodeRequest::class, $options);
    }

    /**
     * The account's sender warehouses.
     *
     * @param array<string, mixed> $options
     */
    public function getWarehouses(array $options = []): RequestInterface
    {
        return $this->createRequest(GetWarehousesRequest::class, $options);
    }

    /**
     * Every provider's offer for a draft.
     *
     * @param array<string, mixed> $options
     */
    public function getPriceComparison(array $options = []): RequestInterface
    {
        return $this->createRequest(GetPriceComparisonRequest::class, $options);
    }

    /**
     * Book a specific provider for a draft (bills the balance).
     *
     * @param array<string, mixed> $options
     */
    public function confirmShippingPrice(array $options = []): RequestInterface
    {
        return $this->createRequest(ConfirmShippingPriceRequest::class, $options);
    }

    /**
     * The 81 provinces (id = plate code).
     *
     * @param array<string, mixed> $options
     */
    public function getStates(array $options = []): RequestInterface
    {
        return $this->createRequest(GetStatesRequest::class, $options);
    }

    /**
     * Districts of a province (`stateId`).
     *
     * @param array<string, mixed> $options
     */
    public function getCities(array $options = []): RequestInterface
    {
        return $this->createRequest(GetCitiesRequest::class, $options);
    }

    public function getBaseUrl(): string
    {
        return AbstractKargonomiRequest::BASE_URL;
    }
}
