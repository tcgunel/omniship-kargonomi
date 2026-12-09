<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Exception;

use Omniship\Common\Exception\OmnishipException;

/**
 * A step the driver performs on the caller's behalf (warehouse lookup,
 * province/district resolution) could not be completed. createShipment()
 * turns it into an unsuccessful response; it only escapes from getData().
 */
class KargonomiException extends \RuntimeException implements OmnishipException
{
    public function __construct(string $message, public readonly ?int $statusCode = null)
    {
        parent::__construct($message);
    }
}
