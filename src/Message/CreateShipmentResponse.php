<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Enum\LabelFormat;
use Omniship\Common\Label;
use Omniship\Common\Message\ShipmentResponse;
use Omniship\Kargonomi\Support\Envelope;
use Omniship\Kargonomi\Support\ErrorMessage;

/**
 * Outcome of the whole booking. The shipment id and the tracking number are
 * both the Kargonomi shipment id: it is what tracking, cancel and the label
 * endpoint take. The courier's own tracking code arrives later on
 * getTrackingStatus() (getCarrierTrackingCode()).
 *
 * Data keys: status, body (last API answer), success, error, shipmentId,
 * shipment, offers, offer, confirmed, label (binary PDF).
 */
class CreateShipmentResponse extends AbstractKargonomiResponse implements ShipmentResponse
{
    public function isSuccessful(): bool
    {
        return $this->value('success') === true;
    }

    public function getMessage(): ?string
    {
        $error = $this->value('error');

        if (is_string($error) && $error !== '') {
            return $error;
        }

        if ($this->isSuccessful()) {
            return null;
        }

        $message = ErrorMessage::extract($this->payload());

        return $message !== '' ? $message : 'Kargonomi gönderiyi oluşturamadı.';
    }

    public function getShipmentId(): ?string
    {
        $id = $this->value('shipmentId');

        return is_string($id) && $id !== '' ? $id : null;
    }

    public function getTrackingNumber(): ?string
    {
        return $this->getShipmentId();
    }

    /**
     * The courier barcode when Kargonomi already returns one on confirm.
     */
    public function getBarcode(): ?string
    {
        foreach (['confirmed', 'shipment'] as $key) {
            $row = $this->value($key);

            if (is_array($row)) {
                /** @var array<string, mixed> $row */
                $barcode = Envelope::string($row, 'shipping_webservice_barcode');

                if ($barcode !== null) {
                    return $barcode;
                }
            }
        }

        return null;
    }

    public function getLabel(): ?Label
    {
        $content = $this->value('label');
        $shipmentId = $this->getShipmentId();

        if (!is_string($content) || $content === '' || $shipmentId === null) {
            return null;
        }

        return new Label(
            trackingNumber: $shipmentId,
            content: $content,
            format: LabelFormat::PDF,
            barcode: $this->getBarcode(),
            shipmentId: $shipmentId,
        );
    }

    /**
     * The chosen offer's price. Kargonomi quotes prices excluding VAT
     * ("22.67 + KDV").
     */
    public function getTotalCharge(): ?float
    {
        return $this->offer()['amount'] ?? null;
    }

    public function getCurrency(): ?string
    {
        return $this->offer() !== null ? 'TRY' : null;
    }

    public function getShippingProviderId(): ?int
    {
        return $this->offer()['id'] ?? null;
    }

    public function getShippingProviderName(): ?string
    {
        return $this->offer()['name'] ?? null;
    }

    /**
     * The offer's price exactly as Kargonomi shows it, e.g. "22.67 + KDV".
     */
    public function getShippingPrice(): ?string
    {
        return $this->offer()['price'] ?? null;
    }

    /**
     * Every offer from the price comparison.
     *
     * @return list<array{id: int, name: string, slug: ?string, price: string, amount: ?float}>
     */
    public function getOffers(): array
    {
        $offers = $this->value('offers');

        /** @var list<array{id: int, name: string, slug: ?string, price: string, amount: ?float}> */
        return is_array($offers) ? $offers : [];
    }

    /**
     * @return array{id: int, name: string, slug: ?string, price: string, amount: ?float}|null
     */
    private function offer(): ?array
    {
        $offer = $this->value('offer');

        /** @var array{id: int, name: string, slug: ?string, price: string, amount: ?float}|null */
        return is_array($offer) ? $offer : null;
    }

    private function value(string $key): mixed
    {
        return is_array($this->data) ? ($this->data[$key] ?? null) : null;
    }
}
