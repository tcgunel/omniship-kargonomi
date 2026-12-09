<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Exception\InvalidRequestException;
use Omniship\Common\Message\ResponseInterface;

/**
 * `POST /shipments/cancel` `{shipment_id}`. Kargonomi allows it only within
 * 36 hours and only while the shipment is `ready`.
 */
class CancelShipmentRequest extends AbstractKargonomiRequest
{
    protected function getEndpoint(): string
    {
        return 'shipments/cancel';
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

        return ['shipment_id' => self::idValue($shipmentId)];
    }

    protected function createResponse(mixed $data): ResponseInterface
    {
        return new CancelShipmentResponse($this, $data);
    }
}
