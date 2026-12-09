<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Message\CancelResponse;

class CancelShipmentResponse extends AbstractKargonomiResponse implements CancelResponse
{
    public function isCancelled(): bool
    {
        return $this->isSuccessful();
    }
}
