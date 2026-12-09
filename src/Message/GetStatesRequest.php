<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Message\ResponseInterface;

/**
 * `GET /states` — the 81 provinces; `id` equals the plate code.
 */
class GetStatesRequest extends AbstractKargonomiRequest
{
    protected function getEndpoint(): string
    {
        return 'states';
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
        return new GetStatesResponse($this, $data);
    }
}
