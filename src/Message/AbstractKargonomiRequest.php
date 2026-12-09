<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Exception\HttpException;
use Omniship\Common\Message\AbstractHttpRequest;
use Omniship\Common\Message\ResponseInterface;
use Omniship\Kargonomi\Exception\KargonomiException;
use Omniship\Kargonomi\Support\Envelope;
use Omniship\Kargonomi\Support\ErrorMessage;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException as CacheInvalidArgumentException;

/**
 * Shared plumbing for every Kargonomi request: the static Bearer token, JSON
 * and form transport, and the cached district lookup.
 *
 * Kargonomi has no sandbox. `testMode` is accepted for interface
 * compatibility but every request goes to production.
 *
 * Responses receive `['status' => <HTTP status>, 'body' => <decoded JSON>]`.
 */
abstract class AbstractKargonomiRequest extends AbstractHttpRequest
{
    public const BASE_URL = 'https://app.kargonomi.com.tr/api/v1';

    private const CITIES_CACHE_TTL = 86400;

    abstract protected function getEndpoint(): string;

    abstract protected function getHttpMethod(): string;

    abstract protected function createResponse(mixed $data): ResponseInterface;

    public function getToken(): string
    {
        return (string) ($this->getParameter('token') ?? '');
    }

    public function setToken(string $token): static
    {
        return $this->setParameter('token', trim($token));
    }

    /**
     * Sent as the sender's tax number when the warehouse's has fewer than the
     * 11 characters Kargonomi demands (a company's 10-digit VKN).
     */
    public function getSenderTaxNumber(): string
    {
        $value = trim((string) ($this->getParameter('senderTaxNumber') ?? ''));

        return $value !== '' ? $value : '11111111111';
    }

    public function setSenderTaxNumber(string $senderTaxNumber): static
    {
        return $this->setParameter('senderTaxNumber', $senderTaxNumber);
    }

    /**
     * Sender warehouse; 0 means "look up the main one".
     */
    public function getWarehouseId(): int
    {
        return (int) ($this->getParameter('warehouseId') ?? 0);
    }

    public function setWarehouseId(int $warehouseId): static
    {
        return $this->setParameter('warehouseId', $warehouseId);
    }

    /**
     * Provider to confirm; -1 means "cheapest priced offer".
     */
    public function getShippingProviderId(): int
    {
        return (int) ($this->getParameter('shippingProviderId') ?? -1);
    }

    public function setShippingProviderId(int $shippingProviderId): static
    {
        return $this->setParameter('shippingProviderId', $shippingProviderId);
    }

    public function getCache(): ?CacheInterface
    {
        $cache = $this->getParameter('cache');

        return $cache instanceof CacheInterface ? $cache : null;
    }

    public function setCache(?CacheInterface $cache): static
    {
        return $this->setParameter('cache', $cache);
    }

    protected function getBaseUrl(): string
    {
        return self::BASE_URL;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function sendData(array $data): ResponseInterface
    {
        $result = $this->call($this->getHttpMethod(), $this->getEndpoint(), $data === [] ? null : $data);

        return $this->response = $this->createResponse($this->requireJson($result));
    }

    /**
     * One HTTP round trip. Never throws on an HTTP error status; transport
     * failures surface as HttpException from sendHttpRequest().
     *
     * @param array<string, mixed>|null $json
     * @param array<string, scalar>|null $form
     * @return array{status: int, body: mixed, raw: string, url: string}
     */
    protected function call(string $method, string $path, ?array $json = null, ?array $form = null): array
    {
        $url = $this->getBaseUrl() . '/' . ltrim($path, '/');

        $headers = [
            'Accept' => 'application/json',
            'Authorization' => 'Bearer ' . $this->getToken(),
        ];

        $body = null;

        if ($form !== null) {
            $headers['Content-Type'] = 'application/x-www-form-urlencoded';
            $body = http_build_query($form);
        } elseif ($json !== null) {
            $headers['Content-Type'] = 'application/json';
            $body = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        $response = $this->sendHttpRequest(method: $method, url: $url, headers: $headers, body: $body);
        $raw = (string) $response->getBody();

        return [
            'status' => $response->getStatusCode(),
            'body' => $raw === '' ? null : json_decode($raw, true),
            'raw' => $raw,
            'url' => $url,
        ];
    }

    /**
     * @param array{status: int, body: mixed, raw: string, url: string} $result
     * @return array{status: int, body: mixed}
     */
    protected function requireJson(array $result): array
    {
        $isEmptySuccess = $result['raw'] === '' && $result['status'] >= 200 && $result['status'] < 300;

        if (!$isEmptySuccess && !is_array($result['body']) && !is_string($result['body'])) {
            throw new HttpException(
                "Kargonomi API request to {$result['url']} failed with HTTP {$result['status']}: {$result['raw']}",
                statusCode: $result['status'],
                responseBody: $result['raw'],
            );
        }

        return ['status' => $result['status'], 'body' => $result['body']];
    }

    /**
     * @param array{status: int, body: mixed} $result
     */
    protected static function isOk(array $result): bool
    {
        $body = $result['body'];

        if (is_array($body) && (($body['success'] ?? null) === false || ($body['status'] ?? null) === false)) {
            return false;
        }

        return $result['status'] >= 200 && $result['status'] < 300;
    }

    /**
     * Districts of one province from `GET /cities/{stateId}`, cached for a
     * day when a PSR-16 cache was given. District lists are the same for
     * every account, so the key is not scoped to the token.
     *
     * @return list<array<string, mixed>>
     *
     * @throws KargonomiException when the API refuses
     */
    protected function fetchCities(int $stateId): array
    {
        $cache = $this->getCache();
        $key = 'omniship_kargonomi_cities_' . $stateId;

        if ($cache !== null) {
            try {
                $cached = $cache->get($key);
            } catch (CacheInvalidArgumentException) {
                $cached = null;
            }

            if (is_array($cached) && $cached !== []) {
                return Envelope::list($cached);
            }
        }

        $result = $this->requireJson($this->call('GET', 'cities/' . $stateId));

        if (!self::isOk($result)) {
            $message = ErrorMessage::extract($result['body']);

            throw new KargonomiException(
                'Kargonomi ilçe listesi alınamadı' . ($message !== '' ? ': ' . $message : '.'),
                $result['status'],
            );
        }

        $rows = Envelope::list($result['body']);

        if ($cache !== null && $rows !== []) {
            try {
                $cache->set($key, $rows, self::CITIES_CACHE_TTL);
            } catch (CacheInvalidArgumentException) {
                // A failed cache write only costs a request next time.
            }
        }

        return $rows;
    }

    /**
     * Shipment id from the shipmentId / trackingNumber parameters (both hold
     * the Kargonomi shipment id in a host app; shipmentId wins).
     */
    protected function resolveShipmentId(): ?string
    {
        foreach ([$this->getShipmentId(), $this->getTrackingNumber()] as $candidate) {
            if (is_scalar($candidate) && trim((string) $candidate) !== '') {
                return trim((string) $candidate);
            }
        }

        return null;
    }

    /**
     * Numeric ids are sent as integers, anything else untouched.
     */
    protected static function idValue(string $id): int|string
    {
        return ctype_digit($id) ? (int) $id : $id;
    }
}
