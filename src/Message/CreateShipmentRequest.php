<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Exception\HttpException;
use Omniship\Common\Message\ResponseInterface;
use Omniship\Kargonomi\Exception\KargonomiException;
use Omniship\Kargonomi\Support\Envelope;
use Omniship\Kargonomi\Support\ErrorMessage;
use Omniship\Kargonomi\Support\LabelParser;
use Omniship\Kargonomi\Support\Offers;

/**
 * Books a shipment end to end in one send():
 *
 * 1. `POST /shipments` creates a draft (sender warehouse, recipient, parcels);
 * 2. `GET /shipment-price-comparison/{id}` lists the providers' offers;
 * 3. `POST /confirm-shipping-price` books the configured provider, or the
 *    cheapest priced one when `shippingProviderId` is -1 — this bills the
 *    merchant's Kargonomi balance;
 * 4. `GET /shipments/{id}/barcode?format=pdf` fetches the label, best effort.
 *
 * Every failure becomes an unsuccessful response with a merchant-readable
 * message. Cash on delivery is refused before any request is made: the
 * Kargonomi API has no COD fields.
 */
class CreateShipmentRequest extends AbstractKargonomiRequest
{
    use BuildsShipmentPayload;

    public const COD_UNSUPPORTED_MESSAGE = 'Kargonomi kapıda ödemeli gönderi desteklemiyor.';

    public const NO_OFFER_MESSAGE = 'Bu adrese teklif veren kargo firması yok';

    protected function getEndpoint(): string
    {
        return 'shipments';
    }

    protected function getHttpMethod(): string
    {
        return 'POST';
    }

    public function getCashOnDelivery(): bool
    {
        return (bool) ($this->getParameter('cashOnDelivery') ?? false);
    }

    public function setCashOnDelivery(bool $cashOnDelivery): static
    {
        return $this->setParameter('cashOnDelivery', $cashOnDelivery);
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->buildShipmentPayload();
    }

    public function send(): ResponseInterface
    {
        if ($this->getCashOnDelivery()) {
            return $this->fail(self::COD_UNSUPPORTED_MESSAGE);
        }

        try {
            $data = $this->getData();
        } catch (KargonomiException $e) {
            return $this->fail($e->getMessage(), $e->statusCode ?? 0);
        }

        return $this->sendData($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function sendData(array $data): ResponseInterface
    {
        $created = $this->requireJson($this->call('POST', 'shipments', $data));

        if (!self::isOk($created)) {
            return $this->finish($created + ['success' => false]);
        }

        $shipmentId = Envelope::shipmentId($created['body']);

        if ($shipmentId === null) {
            return $this->finish($created + [
                'success' => false,
                'error' => 'Kargonomi gönderi numarası döndürmedi.',
            ]);
        }

        $state = [
            'shipmentId' => $shipmentId,
            'shipment' => Envelope::shipment($created['body']),
        ];

        // From here on a draft exists on Kargonomi: never lose its id to an
        // exception.
        try {
            return $this->book($state);
        } catch (HttpException $e) {
            return $this->finish($state + [
                'status' => $e->statusCode ?? 0,
                'body' => null,
                'success' => false,
                'error' => 'Kargonomi isteği başarısız: ' . $e->getMessage(),
            ]);
        }
    }

    /**
     * @param array{shipmentId: string, shipment: array<string, mixed>} $state
     */
    private function book(array $state): ResponseInterface
    {
        $shipmentId = $state['shipmentId'];

        $comparison = $this->requireJson($this->call('GET', 'shipment-price-comparison/' . rawurlencode($shipmentId)));

        if (!self::isOk($comparison)) {
            return $this->finish($state + $comparison + ['success' => false]);
        }

        $offers = Offers::normalize($comparison['body']);
        $state['offers'] = $offers;

        $offer = $this->chooseOffer($offers);

        if (is_string($offer)) {
            return $this->finish($state + $comparison + ['success' => false, 'error' => $offer]);
        }

        $state['offer'] = $offer;

        $confirm = $this->requireJson($this->call('POST', 'confirm-shipping-price', form: [
            'shipment_id' => $shipmentId,
            'shipping_provider_id' => $offer['id'],
        ]));

        if (!self::isOk($confirm)) {
            return $this->finish($state + $confirm + ['success' => false]);
        }

        $state['confirmed'] = Envelope::shipment($confirm['body']);
        $state['label'] = $this->fetchLabel($shipmentId);

        return $this->finish($state + $confirm + ['success' => true]);
    }

    /**
     * The configured provider's offer, or the cheapest priced one for -1;
     * a merchant-readable reason when there is none.
     *
     * @param list<array{id: int, name: string, slug: ?string, price: string, amount: ?float}> $offers
     * @return array{id: int, name: string, slug: ?string, price: string, amount: ?float}|string
     */
    private function chooseOffer(array $offers): array|string
    {
        $providerId = $this->getShippingProviderId();

        if ($providerId === Offers::AUTOMATIC_ID) {
            $cheapest = Offers::cheapest($offers);

            if ($cheapest !== null) {
                return $cheapest;
            }

            $reasons = Offers::describeRefusals($offers);

            return self::NO_OFFER_MESSAGE . ($reasons !== '' ? ' (' . $reasons . ').' : '.');
        }

        $offer = Offers::find($offers, $providerId);

        if ($offer === null) {
            return sprintf('Seçilen kargo firması (#%d) bu gönderi için teklif listesinde yok.', $providerId);
        }

        if ($offer['amount'] === null) {
            return $offer['name'] . ' bu adrese teklif vermiyor' . ($offer['price'] !== '' ? ': ' . $offer['price'] : '.');
        }

        return $offer;
    }

    /**
     * The label exists only once the provider has booked the parcel; any
     * failure here just means "no label yet".
     */
    private function fetchLabel(string $shipmentId): ?string
    {
        try {
            $result = $this->call('GET', 'shipments/' . rawurlencode($shipmentId) . '/barcode?format=pdf');
        } catch (HttpException) {
            return null;
        }

        if ($result['status'] < 200 || $result['status'] >= 300) {
            return null;
        }

        return LabelParser::parse($result['raw']);
    }

    private function fail(string $message, int $status = 0): ResponseInterface
    {
        return $this->finish([
            'status' => $status,
            'body' => null,
            'success' => false,
            'error' => $message,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function finish(array $data): ResponseInterface
    {
        return $this->response = $this->createResponse($data);
    }

    protected function createResponse(mixed $data): ResponseInterface
    {
        return new CreateShipmentResponse($this, $data);
    }
}
