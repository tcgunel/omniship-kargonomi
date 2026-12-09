<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Exception\InvalidRequestException;
use Omniship\Common\Message\ResponseInterface;

/**
 * `GET /shipments/{id}`. Takes the Kargonomi shipment id as `shipmentId` or
 * `trackingNumber` (createShipment() returns it under both names).
 */
class GetTrackingStatusRequest extends AbstractKargonomiRequest
{
    protected function getEndpoint(): string
    {
        return 'shipments/' . rawurlencode($this->requireShipmentId());
    }

    protected function getHttpMethod(): string
    {
        return 'GET';
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        $this->validate('token');
        $this->requireShipmentId();

        return [];
    }

    private function requireShipmentId(): string
    {
        return $this->resolveShipmentId()
            ?? throw new InvalidRequestException('One of shipmentId or trackingNumber is required.');
    }

    protected function createResponse(mixed $data): ResponseInterface
    {
        return new GetTrackingStatusResponse($this, $data, $this->requireShipmentId());
    }
}
