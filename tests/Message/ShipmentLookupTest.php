<?php

declare(strict_types=1);

use Omniship\Common\Enum\LabelFormat;
use Omniship\Common\Enum\ShipmentStatus;
use Omniship\Common\Exception\HttpException;
use Omniship\Common\Exception\InvalidRequestException;
use Omniship\Kargonomi\Message\CancelShipmentRequest;
use Omniship\Kargonomi\Message\CancelShipmentResponse;
use Omniship\Kargonomi\Message\GetBarcodeRequest;
use Omniship\Kargonomi\Message\GetBarcodeResponse;
use Omniship\Kargonomi\Message\GetTrackingStatusRequest;
use Omniship\Kargonomi\Message\GetTrackingStatusResponse;

use function Omniship\Kargonomi\Tests\kgBody;
use function Omniship\Kargonomi\Tests\kgJson;
use function Omniship\Kargonomi\Tests\kgPdf;
use function Omniship\Kargonomi\Tests\kgRequest;
use function Omniship\Kargonomi\Tests\kgShipmentRow;

describe('getTrackingStatus', function () {
    it('reads the shipment and maps its status', function () {
        $captured = [];

        /** @var GetTrackingStatusResponse $response */
        $response = kgRequest(
            GetTrackingStatusRequest::class,
            [kgJson(['data' => kgShipmentRow(['status_label' => 'Kargoya verildi'])])],
            ['trackingNumber' => '98765'],
            $captured,
        )->send();

        $info = $response->getTrackingInfo();

        expect((string) $captured[0]->getUri())->toBe('https://app.kargonomi.com.tr/api/v1/shipments/98765')
            ->and($captured[0]->getMethod())->toBe('GET')
            ->and($response->isSuccessful())->toBeTrue()
            ->and($response->getStatus())->toBe('webservice_shipment_started')
            ->and($response->getStatusName())->toBe('Kargoya verildi')
            ->and($response->getCarrierTrackingCode())->toBe('YK123456789')
            ->and($response->getCarrierTrackingUrl())->toBeNull()
            ->and($response->getCarrierBarcode())->toBe('7340012345678')
            ->and($response->getShippingProviderName())->toBe('Sürat Kargo')
            ->and($info->trackingNumber)->toBe('98765')
            ->and($info->status)->toBe(ShipmentStatus::IN_TRANSIT)
            ->and($info->carrier)->toBe('Sürat Kargo')
            ->and($info->events)->toHaveCount(1)
            ->and($info->events[0]->status)->toBe(ShipmentStatus::IN_TRANSIT)
            ->and($info->events[0]->description)->toBe('Kargoya verildi')
            ->and($info->events[0]->occurredAt->format('Y-m-d H:i'))->toBe('2026-12-09 10:15');
    });

    it('prefers shipmentId over trackingNumber', function () {
        $captured = [];
        kgRequest(GetTrackingStatusRequest::class, [kgJson(kgShipmentRow())], [
            'shipmentId' => '111',
            'trackingNumber' => '222',
        ], $captured)->send();

        expect((string) $captured[0]->getUri())->toEndWith('/shipments/111');
    });

    it('falls back to the barcode and the Turkish status label', function () {
        /** @var GetTrackingStatusResponse $response */
        $response = kgRequest(GetTrackingStatusRequest::class, [kgJson(kgShipmentRow([
            'status' => 'webservice_shipment_delivered',
            'shipping_webservice_tracking_code' => null,
            'shipping_provider_name' => null,
        ]))], ['trackingNumber' => '98765'])->send();

        expect($response->getCarrierTrackingCode())->toBe('7340012345678')
            ->and($response->getStatusName())->toBe('Teslim edildi')
            ->and($response->getTrackingInfo()->status)->toBe(ShipmentStatus::DELIVERED)
            ->and($response->getTrackingInfo()->carrier)->toBe('Kargonomi');
    });

    it('passes a tracking URL through when the API gives one', function () {
        /** @var GetTrackingStatusResponse $response */
        $response = kgRequest(GetTrackingStatusRequest::class, [kgJson(['shipment' => kgShipmentRow([
            'shipping_webservice_tracking_url' => 'https://kargo.example/track/YK1',
        ])])], ['trackingNumber' => '98765'])->send();

        expect($response->getCarrierTrackingUrl())->toBe('https://kargo.example/track/YK1');
    });

    it('reports an unknown shipment as unsuccessful with the API message', function () {
        /** @var GetTrackingStatusResponse $response */
        $response = kgRequest(GetTrackingStatusRequest::class, [
            kgJson(['message' => 'No query results for model [App\\Models\\Shipment] 1'], 404),
        ], ['trackingNumber' => '1'])->send();

        expect($response->isSuccessful())->toBeFalse()
            ->and($response->getCode())->toBe('404')
            ->and($response->getMessage())->toBe('No query results for model [App\\Models\\Shipment] 1')
            ->and($response->getTrackingInfo()->status)->toBe(ShipmentStatus::UNKNOWN);
    });

    it('requires an identifier', function () {
        expect(fn () => kgRequest(GetTrackingStatusRequest::class, [], [])->getData())
            ->toThrow(InvalidRequestException::class);
    });

    it('throws on a non-JSON answer', function () {
        expect(fn () => kgRequest(GetTrackingStatusRequest::class, [
            ['body' => '<html>oops</html>', 'status' => 500],
        ], ['trackingNumber' => '1'])->send())->toThrow(HttpException::class);
    });
});

describe('cancelShipment', function () {
    it('posts the shipment id', function () {
        $captured = [];

        /** @var CancelShipmentResponse $response */
        $response = kgRequest(CancelShipmentRequest::class, [
            kgJson(['message' => 'Gönderi iptal edildi.']),
        ], ['shipmentId' => '98765'], $captured)->send();

        expect((string) $captured[0]->getUri())->toBe('https://app.kargonomi.com.tr/api/v1/shipments/cancel')
            ->and($captured[0]->getMethod())->toBe('POST')
            ->and(kgBody($captured[0]))->toBe(['shipment_id' => 98765])
            ->and($response->isSuccessful())->toBeTrue()
            ->and($response->isCancelled())->toBeTrue()
            ->and($response->getMessage())->toBe('Gönderi iptal edildi.');
    });

    it('accepts trackingNumber as the identifier', function () {
        $captured = [];
        kgRequest(CancelShipmentRequest::class, [kgJson([])], ['trackingNumber' => '98765'], $captured)->send();

        expect(kgBody($captured[0]))->toBe(['shipment_id' => 98765]);
    });

    it('reports the refusal outside the cancel window', function () {
        /** @var CancelShipmentResponse $response */
        $response = kgRequest(CancelShipmentRequest::class, [
            kgJson(['message' => 'Sadece hazır durumundaki gönderiler iptal edilebilir.'], 422),
        ], ['shipmentId' => '98765'])->send();

        expect($response->isCancelled())->toBeFalse()
            ->and($response->getMessage())->toBe('Sadece hazır durumundaki gönderiler iptal edilebilir.');
    });

    it('treats an explicit success=false as not cancelled', function () {
        /** @var CancelShipmentResponse $response */
        $response = kgRequest(CancelShipmentRequest::class, [
            kgJson(['success' => false, 'message' => '36 saat geçti.']),
        ], ['shipmentId' => '98765'])->send();

        expect($response->isCancelled())->toBeFalse();
    });

    it('requires a shipment id', function () {
        expect(fn () => kgRequest(CancelShipmentRequest::class, [], [])->getData())
            ->toThrow(InvalidRequestException::class);
    });
});

describe('getBarcode', function () {
    it('returns the decoded PDF label', function () {
        $captured = [];

        /** @var GetBarcodeResponse $response */
        $response = kgRequest(GetBarcodeRequest::class, [
            kgJson(['data' => ['barcode' => base64_encode(kgPdf())]]),
        ], ['shipmentId' => '98765'], $captured)->send();

        expect((string) $captured[0]->getUri())
            ->toBe('https://app.kargonomi.com.tr/api/v1/shipments/98765/barcode?format=pdf')
            ->and($response->isSuccessful())->toBeTrue()
            ->and($response->isPending())->toBeFalse()
            ->and($response->getLabel()?->content)->toBe(kgPdf())
            ->and($response->getLabel()?->format)->toBe(LabelFormat::PDF)
            ->and($response->getLabel()?->shipmentId)->toBe('98765');
    });

    it('accepts a raw PDF body', function () {
        /** @var GetBarcodeResponse $response */
        $response = kgRequest(GetBarcodeRequest::class, [
            ['body' => kgPdf(), 'status' => 200],
        ], ['shipmentId' => '98765'])->send();

        expect($response->getLabel()?->content)->toBe(kgPdf());
    });

    it('treats a missing label as pending, not an exception', function () {
        /** @var GetBarcodeResponse $response */
        $response = kgRequest(GetBarcodeRequest::class, [
            kgJson(['message' => 'Barkod henüz hazır değil.'], 422),
        ], ['shipmentId' => '98765'])->send();

        expect($response->isSuccessful())->toBeFalse()
            ->and($response->isPending())->toBeTrue()
            ->and($response->getLabel())->toBeNull()
            ->and($response->getMessage())->toBe('Barkod henüz hazır değil.');
    });

    it('explains a pending label without an API message', function () {
        /** @var GetBarcodeResponse $response */
        $response = kgRequest(GetBarcodeRequest::class, [
            ['body' => '<html>Server Error</html>', 'status' => 500],
        ], ['shipmentId' => '98765'])->send();

        expect($response->isPending())->toBeTrue()
            ->and($response->getMessage())->toBe('Etiket henüz hazır değil.');
    });

    it('does not call an unauthorised token pending', function () {
        /** @var GetBarcodeResponse $response */
        $response = kgRequest(GetBarcodeRequest::class, [
            kgJson(['message' => 'Unauthenticated.'], 401),
        ], ['shipmentId' => '98765'])->send();

        expect($response->isPending())->toBeFalse()
            ->and($response->getMessage())->toBe('Unauthenticated.');
    });
});
