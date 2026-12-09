<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Message\AbstractResponse;
use Omniship\Kargonomi\Support\ErrorMessage;

/**
 * Responses carry `['status' => HTTP status, 'body' => decoded JSON]`.
 * Success is a 2xx status without an explicit `success: false`.
 */
abstract class AbstractKargonomiResponse extends AbstractResponse
{
    protected function payload(): mixed
    {
        return is_array($this->data) ? ($this->data['body'] ?? null) : null;
    }

    protected function httpStatus(): int
    {
        return is_array($this->data) ? (int) ($this->data['status'] ?? 0) : 0;
    }

    public function getCode(): ?string
    {
        $status = $this->httpStatus();

        return $status > 0 ? (string) $status : null;
    }

    public function isSuccessful(): bool
    {
        $payload = $this->payload();

        if (is_array($payload) && (($payload['success'] ?? null) === false || ($payload['status'] ?? null) === false)) {
            return false;
        }

        $status = $this->httpStatus();

        return $status >= 200 && $status < 300;
    }

    /**
     * The first validation error, else the API's `message`/`error`.
     */
    public function getMessage(): ?string
    {
        $message = ErrorMessage::extract($this->payload());

        return $message !== '' ? $message : null;
    }
}
