<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Exception\InvalidRequestException;
use Omniship\Common\Message\ResponseInterface;
use Omniship\Kargonomi\Support\Offers;

/**
 * `POST /confirm-shipping-price` (form fields `shipment_id`,
 * `shipping_provider_id`) — books the provider and bills the merchant's
 * Kargonomi balance. createShipment() already does this; use it directly
 * only for a manual "pick a provider" flow.
 */
class ConfirmShippingPriceRequest extends AbstractKargonomiRequest
{
    protected function getEndpoint(): string
    {
        return 'confirm-shipping-price';
    }

    protected function getHttpMethod(): string
    {
        return 'POST';
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        $this->validate('token');

        $shipmentId = $this->resolveShipmentId()
            ?? throw new InvalidRequestException('The shipmentId parameter is required');

        if ($this->getShippingProviderId() === Offers::AUTOMATIC_ID || $this->getShippingProviderId() === 0) {
            throw new InvalidRequestException('A concrete shippingProviderId is required to confirm a price');
        }

        return [
            'shipment_id' => $shipmentId,
            'shipping_provider_id' => $this->getShippingProviderId(),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function sendData(array $data): ResponseInterface
    {
        /** @var array<string, scalar> $data */
        $result = $this->call('POST', $this->getEndpoint(), form: $data);

        return $this->response = $this->createResponse($this->requireJson($result));
    }

    protected function createResponse(mixed $data): ResponseInterface
    {
        return new ConfirmShippingPriceResponse($this, $data);
    }
}
