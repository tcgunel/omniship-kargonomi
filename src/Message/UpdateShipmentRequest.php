<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Exception\InvalidRequestException;
use Omniship\Common\Message\ResponseInterface;

/**
 * `PATCH /shipments/{id}` — replaces a draft's sender, recipient and parcels
 * with the same body createShipment() sends. Only drafts can be changed.
 */
class UpdateShipmentRequest extends AbstractKargonomiRequest
{
    use BuildsShipmentPayload;

    protected function getEndpoint(): string
    {
        return 'shipments/' . rawurlencode($this->requireShipmentId());
    }

    protected function getHttpMethod(): string
    {
        return 'PATCH';
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        $this->requireShipmentId();

        return $this->buildShipmentPayload();
    }

    private function requireShipmentId(): string
    {
        return $this->resolveShipmentId()
            ?? throw new InvalidRequestException('The shipmentId parameter is required');
    }

    protected function createResponse(mixed $data): ResponseInterface
    {
        return new UpdateShipmentResponse($this, $data);
    }
}
