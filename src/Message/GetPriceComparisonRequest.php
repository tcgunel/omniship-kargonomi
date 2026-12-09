<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Exception\InvalidRequestException;
use Omniship\Common\Message\ResponseInterface;

/**
 * `GET /shipment-price-comparison/{id}` — every provider's offer for a draft.
 */
class GetPriceComparisonRequest extends AbstractKargonomiRequest
{
    protected function getEndpoint(): string
    {
        return 'shipment-price-comparison/' . rawurlencode($this->requireShipmentId());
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
            ?? throw new InvalidRequestException('The shipmentId parameter is required');
    }

    protected function createResponse(mixed $data): ResponseInterface
    {
        return new GetPriceComparisonResponse($this, $data);
    }
}
