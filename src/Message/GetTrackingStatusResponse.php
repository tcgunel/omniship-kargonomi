<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Enum\ShipmentStatus;
use Omniship\Common\Message\RequestInterface;
use Omniship\Common\Message\TrackingResponse;
use Omniship\Common\TrackingEvent;
use Omniship\Common\TrackingInfo;
use Omniship\Kargonomi\Support\Envelope;
use Omniship\Kargonomi\Support\StatusMap;

/**
 * Kargonomi exposes the current status only (no event history), so the
 * tracking info carries one synthesised event dated `updated_at`.
 */
class GetTrackingStatusResponse extends AbstractKargonomiResponse implements TrackingResponse
{
    private const TRACKING_URL_KEYS = [
        'shipping_webservice_tracking_url',
        'shipping_tracking_url',
        'tracking_url',
        'tracking_link',
    ];

    public function __construct(
        RequestInterface $request,
        mixed $data,
        private readonly ?string $requestedId = null,
    ) {
        parent::__construct($request, $data);
    }

    public static function mapStatus(?string $status): ShipmentStatus
    {
        return StatusMap::map($status);
    }

    public function getTrackingInfo(): TrackingInfo
    {
        $shipment = $this->getShipment();
        $trackingNumber = Envelope::string($shipment, 'id') ?? $this->requestedId ?? '';
        $status = $this->isSuccessful() ? StatusMap::map($this->getStatus()) : ShipmentStatus::UNKNOWN;

        $events = [];
        $occurredAt = self::parseDate($shipment['updated_at'] ?? null);

        if ($status !== ShipmentStatus::UNKNOWN && $occurredAt !== null) {
            $events[] = new TrackingEvent(
                status: $status,
                description: $this->getStatusName() ?? '',
                occurredAt: $occurredAt,
            );
        }

        return new TrackingInfo(
            trackingNumber: $trackingNumber,
            status: $status,
            events: $events,
            carrier: $this->getShippingProviderName() ?? 'Kargonomi',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getShipment(): array
    {
        return $this->isSuccessful() ? Envelope::shipment($this->payload()) : [];
    }

    /**
     * Raw Kargonomi status, e.g. "webservice_shipment_started".
     */
    public function getStatus(): ?string
    {
        return Envelope::string($this->getShipment(), 'status');
    }

    /**
     * `status_label` when the API sends one, else a Turkish label.
     */
    public function getStatusName(): ?string
    {
        return Envelope::string($this->getShipment(), 'status_label') ?? StatusMap::label($this->getStatus());
    }

    /**
     * The courier's tracking code (`shipping_webservice_tracking_code`), else
     * its barcode, else null until the courier issues one.
     */
    public function getCarrierTrackingCode(): ?string
    {
        return Envelope::string($this->getShipment(), 'shipping_webservice_tracking_code')
            ?? $this->getCarrierBarcode();
    }

    /**
     * The courier's tracking page; null unless the API gives a URL.
     */
    public function getCarrierTrackingUrl(): ?string
    {
        foreach (self::TRACKING_URL_KEYS as $key) {
            $url = Envelope::string($this->getShipment(), $key);

            if ($url !== null && filter_var($url, FILTER_VALIDATE_URL) !== false) {
                return $url;
            }
        }

        return null;
    }

    public function getCarrierBarcode(): ?string
    {
        return Envelope::string($this->getShipment(), 'shipping_webservice_barcode');
    }

    public function getShippingProviderName(): ?string
    {
        return Envelope::string($this->getShipment(), 'shipping_provider_name');
    }

    public function getShippingProviderSlug(): ?string
    {
        return Envelope::string($this->getShipment(), 'shipping_provider_slug');
    }

    private static function parseDate(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }
}
