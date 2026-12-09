<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Exception\InvalidRequestException;
use Omniship\Common\Message\ResponseInterface;
use Omniship\Kargonomi\Support\LabelParser;

/**
 * `GET /shipments/{id}/barcode?format=pdf`. The label exists only after the
 * provider booked the parcel; before that the answer is "pending", never an
 * exception.
 */
class GetBarcodeRequest extends AbstractKargonomiRequest
{
    protected function getEndpoint(): string
    {
        return 'shipments/' . rawurlencode($this->requireShipmentId()) . '/barcode?format=pdf';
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

    /**
     * @param array<string, mixed> $data
     */
    public function sendData(array $data): ResponseInterface
    {
        $result = $this->call('GET', $this->getEndpoint());
        $ok = $result['status'] >= 200 && $result['status'] < 300;

        return $this->response = $this->createResponse([
            'status' => $result['status'],
            'body' => $result['body'],
            'label' => $ok ? LabelParser::parse($result['raw']) : null,
        ]);
    }

    private function requireShipmentId(): string
    {
        return $this->resolveShipmentId()
            ?? throw new InvalidRequestException('The shipmentId parameter is required');
    }

    protected function createResponse(mixed $data): ResponseInterface
    {
        return new GetBarcodeResponse($this, $data, $this->requireShipmentId());
    }
}
