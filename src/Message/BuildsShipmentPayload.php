<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Common\Address;
use Omniship\Common\Exception\InvalidRequestException;
use Omniship\Kargonomi\Exception\KargonomiException;
use Omniship\Kargonomi\Support\Buyer;
use Omniship\Kargonomi\Support\Envelope;
use Omniship\Kargonomi\Support\ErrorMessage;
use Omniship\Kargonomi\Support\Districts;
use Omniship\Kargonomi\Support\Packages;
use Omniship\Kargonomi\Support\Phone;
use Omniship\Kargonomi\Support\Provinces;

/**
 * The `{"shipment": {...}}` body shared by `POST /shipments` and
 * `PATCH /shipments/{id}`. Building it resolves the sender warehouse (when
 * `warehouseId` is 0) and the district id, so it may issue GET requests.
 *
 * @mixin AbstractKargonomiRequest
 */
trait BuildsShipmentPayload
{
    private const DEFAULT_CONTENT = 'Ürün';

    public function getInvoiceNumber(): ?string
    {
        $value = $this->getParameter('invoiceNumber');

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    public function setInvoiceNumber(string $invoiceNumber): static
    {
        return $this->setParameter('invoiceNumber', $invoiceNumber);
    }

    public function getReferenceId(): ?string
    {
        $value = $this->getParameter('referenceId');

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    public function setReferenceId(string $referenceId): static
    {
        return $this->setParameter('referenceId', $referenceId);
    }

    /**
     * Parcel content when a package carries no description of its own.
     */
    public function getDescription(): ?string
    {
        $value = $this->getParameter('description');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function setDescription(string $description): static
    {
        return $this->setParameter('description', $description);
    }

    /**
     * @return array{shipment: array<string, mixed>}
     *
     * @throws InvalidRequestException when token or recipient is missing
     * @throws KargonomiException when the warehouse/province/district cannot be resolved
     */
    protected function buildShipmentPayload(): array
    {
        $this->validate('token', 'shipTo');

        $shipTo = $this->getShipTo();

        if (!$shipTo instanceof Address) {
            throw new InvalidRequestException('The shipTo parameter must be an Omniship address');
        }

        [$warehouseId, $warehouseTaxNumber] = $this->resolveWarehouse();

        $provinceInput = $shipTo->city ?? $shipTo->state;
        $stateId = Provinces::plateFor($shipTo->city) ?? Provinces::plateFor($shipTo->state);

        if ($stateId === null) {
            throw new KargonomiException(sprintf('Kargonomi için il bulunamadı: "%s".', (string) $provinceInput));
        }

        $provinceName = (string) Provinces::nameFor($stateId);
        $cityId = Districts::match($this->fetchCities($stateId), $shipTo->district, $provinceName);

        if ($cityId === null) {
            throw new KargonomiException(sprintf(
                'Kargonomi için ilçe bulunamadı: "%s" (%s).',
                (string) $shipTo->district,
                $provinceName,
            ));
        }

        $shipment = ['warehouse_id' => $warehouseId];

        // Kargonomi requires an 11-character sender tax number, so a company
        // warehouse with a 10-digit VKN is refused; send the fallback then.
        if (strlen((string) preg_replace('/\D+/', '', (string) $warehouseTaxNumber)) < 11) {
            $shipment['sender_tax_number'] = $this->getSenderTaxNumber();
        }

        $shipment['buyer_name'] = Buyer::name($shipTo->name ?? $shipTo->company);

        $email = trim((string) $shipTo->email);

        if ($email !== '') {
            $shipment['buyer_email'] = $email;
        }

        $shipment += [
            'buyer_phone' => Phone::normalize($shipTo->phone),
            'buyer_address' => Buyer::address($shipTo->street1, $shipTo->street2, $shipTo->district, $shipTo->city),
            'buyer_state_id' => $stateId,
            'buyer_city_id' => $cityId,
            'packages' => Packages::build(
                $this->getPackages() ?? [],
                $this->getDescription() ?? self::DEFAULT_CONTENT,
                $this->getReferenceId() ?? $this->getInvoiceNumber(),
            ),
        ];

        return ['shipment' => $shipment];
    }

    /**
     * The configured warehouse, else the account's `is_main` one, else the
     * first one listed, with its tax number.
     *
     * @return array{0: int, 1: string|null}
     */
    private function resolveWarehouse(): array
    {
        $result = $this->requireJson($this->call('GET', 'warehouses'));

        if (!self::isOk($result)) {
            $message = ErrorMessage::extract($result['body']);

            throw new KargonomiException(
                'Kargonomi depo listesi alınamadı' . ($message !== '' ? ': ' . $message : '.'),
                $result['status'],
            );
        }

        $warehouses = Envelope::list($result['body']);
        $warehouseId = $this->getWarehouseId() > 0 ? $this->getWarehouseId() : GetWarehousesResponse::pickMainId($warehouses);

        if ($warehouseId === null) {
            throw new KargonomiException(
                'Kargonomi hesabında gönderici adresi (depo) yok. Kargonomi panelinden bir depo adresi ekleyin.',
            );
        }

        $taxNumber = null;

        foreach ($warehouses as $warehouse) {
            if ((int) ($warehouse['id'] ?? 0) === $warehouseId) {
                $taxNumber = is_scalar($warehouse['tax_number'] ?? null) ? (string) $warehouse['tax_number'] : null;
            }
        }

        return [$warehouseId, $taxNumber];
    }
}
