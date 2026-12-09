<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Kargonomi\Support\Envelope;

class GetWarehousesResponse extends AbstractKargonomiResponse
{
    /**
     * Rows as returned: id, name, is_main, contact_name, contact_phone,
     * state, city, address, ...
     *
     * @return list<array<string, mixed>>
     */
    public function getWarehouses(): array
    {
        return $this->isSuccessful() ? Envelope::list($this->payload()) : [];
    }

    /**
     * id => "name — district/province" for a settings dropdown.
     *
     * @return array<int, string>
     */
    public function getWarehouseOptions(): array
    {
        $options = [];

        foreach ($this->getWarehouses() as $warehouse) {
            $id = $warehouse['id'] ?? null;

            if (!is_numeric($id)) {
                continue;
            }

            $name = Envelope::string($warehouse, 'name') ?? (string) $id;
            $place = implode('/', array_filter([
                Envelope::string($warehouse, 'city'),
                Envelope::string($warehouse, 'state'),
            ]));

            $options[(int) $id] = $place !== '' ? $name . ' — ' . $place : $name;
        }

        return $options;
    }

    public function getMainWarehouseId(): ?int
    {
        return self::pickMainId($this->getWarehouses());
    }

    /**
     * The `is_main` warehouse, else the first one.
     *
     * @param list<array<string, mixed>> $warehouses
     */
    public static function pickMainId(array $warehouses): ?int
    {
        $first = null;

        foreach ($warehouses as $warehouse) {
            $id = $warehouse['id'] ?? null;

            if (!is_numeric($id)) {
                continue;
            }

            if (!empty($warehouse['is_main'])) {
                return (int) $id;
            }

            $first ??= (int) $id;
        }

        return $first;
    }
}
