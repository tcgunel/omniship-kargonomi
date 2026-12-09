<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Support;

use Omniship\Common\Enum\ShipmentStatus;

/**
 * Kargonomi shipment `status` values mapped to Omniship statuses, with a
 * Turkish label for when the API sends no `status_label`.
 */
final class StatusMap
{
    /** @var array<string, array{0: ShipmentStatus, 1: string}> */
    private const MAP = [
        'draft' => [ShipmentStatus::PRE_TRANSIT, 'Taslak'],
        'ready' => [ShipmentStatus::PRE_TRANSIT, 'Hazır'],
        'webservice_order_creating' => [ShipmentStatus::PRE_TRANSIT, 'Kargo kaydı oluşturuluyor'],
        'webservice_order_created' => [ShipmentStatus::PRE_TRANSIT, 'Kargo kaydı oluşturuldu'],
        'webservice_order_failed' => [ShipmentStatus::FAILURE, 'Kargo kaydı oluşturulamadı'],
        'webservice_checking_shipment' => [ShipmentStatus::IN_TRANSIT, 'Gönderi kontrol ediliyor'],
        'webservice_shipment_started' => [ShipmentStatus::IN_TRANSIT, 'Gönderi yolda'],
        'webservice_shipment_delivered' => [ShipmentStatus::DELIVERED, 'Teslim edildi'],
        'webservice_shipment_not_delivered' => [ShipmentStatus::FAILURE, 'Teslim edilemedi'],
        'webservice_shipment_returning' => [ShipmentStatus::RETURNED, 'İade sürecinde'],
        'webservice_shipment_missing' => [ShipmentStatus::FAILURE, 'Kayıp'],
        'cancelled' => [ShipmentStatus::CANCELLED, 'İptal edildi'],
        'request_for_cancellation' => [ShipmentStatus::CANCELLED, 'İptal talep edildi'],
    ];

    public static function map(?string $status): ShipmentStatus
    {
        return self::MAP[strtolower(trim((string) $status))][0] ?? ShipmentStatus::UNKNOWN;
    }

    public static function label(?string $status): ?string
    {
        return self::MAP[strtolower(trim((string) $status))][1] ?? null;
    }
}
