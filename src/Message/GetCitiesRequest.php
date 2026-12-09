<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Exception\InvalidRequestException;
use Omniship\Common\Message\ResponseInterface;
use Omniship\Kargonomi\Exception\KargonomiException;

/**
 * `GET /cities/{stateId}` — districts of a province with Kargonomi's own ids.
 * Served from the `cache` parameter when it holds the list.
 */
class GetCitiesRequest extends AbstractKargonomiRequest
{
    protected function getEndpoint(): string
    {
        return 'cities/' . $this->getStateId();
    }

    protected function getHttpMethod(): string
    {
        return 'GET';
    }

    /**
     * Province plate code (1–81).
     */
    public function getStateId(): int
    {
        return (int) ($this->getParameter('stateId') ?? 0);
    }

    public function setStateId(int $stateId): static
    {
        return $this->setParameter('stateId', $stateId);
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        $this->validate('token');

        if ($this->getStateId() <= 0) {
            throw new InvalidRequestException('The stateId parameter is required');
        }

        return [];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function sendData(array $data): ResponseInterface
    {
        try {
            $rows = $this->fetchCities($this->getStateId());
        } catch (KargonomiException $e) {
            return $this->response = $this->createResponse([
                'status' => $e->statusCode ?? 0,
                'body' => ['message' => $e->getMessage()],
            ]);
        }

        return $this->response = $this->createResponse(['status' => 200, 'body' => $rows]);
    }

    protected function createResponse(mixed $data): ResponseInterface
    {
        return new GetCitiesResponse($this, $data);
    }
}
