<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Kargonomi\Support\Offers;

class GetPriceComparisonResponse extends AbstractKargonomiResponse
{
    /**
     * `amount` is the numeric price (VAT excluded), null for refusals such
     * as "Hizmet Dışı Bölge".
     *
     * @return list<array{id: int, name: string, slug: ?string, price: string, amount: ?float}>
     */
    public function getOffers(): array
    {
        return $this->isSuccessful() ? Offers::normalize($this->payload()) : [];
    }

    /**
     * @return array{id: int, name: string, slug: ?string, price: string, amount: ?float}|null
     */
    public function getCheapestOffer(): ?array
    {
        return Offers::cheapest($this->getOffers());
    }
}
