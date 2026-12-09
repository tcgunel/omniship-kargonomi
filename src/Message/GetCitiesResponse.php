<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Kargonomi\Support\Envelope;
use Omniship\Kargonomi\Support\Turkish;

class GetCitiesResponse extends AbstractKargonomiResponse
{
    /**
     * @return list<array<string, mixed>>
     */
    public function getCities(): array
    {
        return $this->isSuccessful() ? Envelope::list($this->payload()) : [];
    }

    /**
     * @return array<int, string>
     */
    public function getCityOptions(): array
    {
        return GetStatesResponse::options($this->getCities());
    }

    /**
     * Kargonomi's id for a district name, compared Turkish-insensitively.
     */
    public function findCityId(string $name): ?int
    {
        foreach ($this->getCityOptions() as $id => $cityName) {
            if (Turkish::same($cityName, $name)) {
                return $id;
            }
        }

        return null;
    }
}
