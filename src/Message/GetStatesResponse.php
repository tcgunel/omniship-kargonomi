<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Message;

use Omniship\Kargonomi\Support\Envelope;

class GetStatesResponse extends AbstractKargonomiResponse
{
    /**
     * @return list<array<string, mixed>>
     */
    public function getStates(): array
    {
        return $this->isSuccessful() ? Envelope::list($this->payload()) : [];
    }

    /**
     * @return array<int, string>
     */
    public function getStateOptions(): array
    {
        return self::options($this->getStates());
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<int, string>
     */
    public static function options(array $rows): array
    {
        $options = [];

        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            $name = Envelope::string($row, 'name');

            if (is_numeric($id) && $name !== null) {
                $options[(int) $id] = $name;
            }
        }

        return $options;
    }
}
