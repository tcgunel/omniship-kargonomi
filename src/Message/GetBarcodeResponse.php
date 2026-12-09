<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Enum\LabelFormat;
use Omniship\Common\Label;
use Omniship\Common\Message\RequestInterface;
use Omniship\Kargonomi\Support\ErrorMessage;

class GetBarcodeResponse extends AbstractKargonomiResponse
{
    public const PENDING_MESSAGE = 'Etiket henüz hazır değil.';

    public function __construct(
        RequestInterface $request,
        mixed $data,
        private readonly ?string $shipmentId = null,
    ) {
        parent::__construct($request, $data);
    }

    public function isSuccessful(): bool
    {
        return $this->getLabel() !== null;
    }

    /**
     * True when there is no label yet but the request itself was fine to
     * make (anything but an authentication/permission refusal).
     */
    public function isPending(): bool
    {
        return $this->getLabel() === null && !in_array($this->httpStatus(), [401, 403], true);
    }

    public function getMessage(): ?string
    {
        if ($this->isSuccessful()) {
            return null;
        }

        $message = ErrorMessage::extract($this->payload());

        return $message !== '' ? $message : self::PENDING_MESSAGE;
    }

    public function getShipmentId(): ?string
    {
        return $this->shipmentId;
    }

    /**
     * The label as an Omniship Label holding the binary PDF.
     */
    public function getLabel(): ?Label
    {
        $content = is_array($this->data) ? ($this->data['label'] ?? null) : null;

        if (!is_string($content) || $content === '') {
            return null;
        }

        return new Label(
            trackingNumber: $this->shipmentId ?? '',
            content: $content,
            format: LabelFormat::PDF,
            shipmentId: $this->shipmentId,
        );
    }
}
