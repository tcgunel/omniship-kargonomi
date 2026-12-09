<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Kargonomi\Support\Envelope;

class UpdateShipmentResponse extends AbstractKargonomiResponse
{
    public function getShipmentId(): ?string
    {
        return Envelope::shipmentId($this->payload());
    }

    /**
     * @return array<string, mixed>
     */
    public function getShipment(): array
    {
        return Envelope::shipment($this->payload());
    }
}
