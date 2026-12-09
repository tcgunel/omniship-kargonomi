<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Message\ResponseInterface;

/**
 * `GET /warehouses` — the account's sender addresses.
 */
class GetWarehousesRequest extends AbstractKargonomiRequest
{
    protected function getEndpoint(): string
    {
        return 'warehouses';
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

        return [];
    }

    protected function createResponse(mixed $data): ResponseInterface
    {
        return new GetWarehousesResponse($this, $data);
    }
}
