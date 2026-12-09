# Omniship Kargonomi

PHP 8.2+ carrier driver for the **Kargonomi REST API** (`https://app.kargonomi.com.tr/api/v1`), built for the [Omniship](https://github.com/tcgunel/omniship) multi-carrier shipping library.

Kargonomi is a shipping aggregator. A shipment is created as a draft, the connected providers (Yurtiçi, Sürat, PTT, ...) each quote a price for it, and confirming one offer books the parcel and bills the merchant's prepaid Kargonomi balance. `createShipment()` runs that whole sequence in one `send()`. With `shippingProviderId = -1` it picks the cheapest priced offer.

---

## Table of contents

- [Setup checklist](#setup-checklist)
- [Quick start](#quick-start)
- [API reference](#api-reference)
  - [createShipment](#createshipment)
  - [updateShipment](#updateshipment)
  - [getTrackingStatus](#gettrackingstatus)
  - [cancelShipment](#cancelshipment)
  - [getBarcode](#getbarcode)
  - [getWarehouses](#getwarehouses)
  - [getPriceComparison / confirmShippingPrice](#getpricecomparison--confirmshippingprice)
  - [getStates / getCities](#getstates--getcities)
- [Address resolution](#address-resolution)
- [District cache](#district-cache)
- [Status mapping](#status-mapping)
- [Errors](#errors)
- [No sandbox](#no-sandbox)
- [Gotchas](#gotchas)
- [Testing](#testing)

---

## Setup checklist

1. **Create an API token** in the Kargonomi panel. It is sent as `Authorization: Bearer <token>` on every call.
2. **Add a sender warehouse** (*depo adresi*) in the panel. Its id is `warehouseId`. Leave it at `0` to use the warehouse marked `is_main` (or the first one).
3. **Top up the balance.** Confirming a price bills it; an empty balance fails at the confirm step.

---

## Quick start

```php
use Omniship\Omniship;
use Omniship\Common\Address;
use Omniship\Common\Package;

$kargonomi = Omniship::create('Kargonomi');
$kargonomi->initialize([
    'token'              => 'api-token-from-panel',
    'warehouseId'        => 0,               // 0 = main warehouse
    'shippingProviderId' => -1,              // -1 = cheapest offer
    'cache'              => Cache::store(),  // optional PSR-16 cache
]);

$response = $kargonomi->createShipment([
    'invoiceNumber' => 'ORD1001',            // parcel barcodes: ORD1001, or ORD1001-1, -2 ...
    'description'   => 'Kitap x1',           // parcel content when a package has none
    'shipTo' => new Address(
        name:     'Ayşe Yılmaz',
        street1:  'Örnek Mah. 5. Sok. No:3',
        city:     'İstanbul',                // province
        district: 'Kadıköy',                 // ilçe
        phone:    '+90 532 123 45 67',
        email:    'ayse@example.com',
    ),
    'packages' => [new Package(weight: 1.2, desi: 2.5)],
])->send();

if ($response->isSuccessful()) {
    $response->getShipmentId();            // "98765": the Kargonomi shipment id
    $response->getTrackingNumber();        // the same id (tracking/cancel/label take it)
    $response->getShippingProviderName();  // "Sürat Kargo"
    $response->getShippingPrice();         // "22.67 + KDV"
    $response->getTotalCharge();           // 22.67 (VAT excluded)
    $response->getLabel()?->content;       // binary PDF, when already available
} else {
    $response->getMessage();               // Turkish, merchant-readable
}
```

---

## API reference

All methods take an options array and return a request; call `->send()`.

### createShipment

Requests, in order:

1. `GET /warehouses`, only when `warehouseId` is 0;
2. `GET /cities/{plate}` to find the district id (cached when `cache` is set);
3. `POST /shipments` with `{"shipment": {...}}`;
4. `GET /shipment-price-comparison/{id}`;
5. `POST /confirm-shipping-price` (form fields `shipment_id`, `shipping_provider_id`). **This bills the balance.**
6. `GET /shipments/{id}/barcode?format=pdf`, best effort. A label that is not ready yet is not an error.

| Option | Meaning |
|---|---|
| `shipTo` | Required. `city` is the province (or `state`), `district` the ilçe. |
| `packages` | Omniship `Package`s. Each unit of `quantity` becomes one Kargonomi parcel. |
| `description` | Parcel `content` for packages without a description (default `Ürün`). |
| `referenceId` / `invoiceNumber` | Base for parcel `barcode`s (`referenceId` wins). Without either, no barcode is sent. |
| `cashOnDelivery` | Must be false. COD is refused without any request: `Kargonomi kapıda ödemeli gönderi desteklemiyor.` |
| `warehouseId`, `shippingProviderId`, `token`, `cache` | Override the carrier parameters for this call. |

Payload normalisation:

| Field | Rule |
|---|---|
| `buyer_name` | Whitespace squashed; a single word is repeated (`Ayşe` → `Ayşe Ayşe`); 5–255 characters. |
| `buyer_phone` | Exactly 10 digits: `+90`, `0090` and a leading `0` are stripped. |
| `buyer_address` | `street1 street2`; under 10 characters it is padded with district and city; capped at 512. |
| `buyer_email` | Sent only when present. |
| `buyer_state_id` | Plate code, resolved locally from the province name. |
| `buyer_city_id` | Kargonomi district id, matched by name (see [Address resolution](#address-resolution)). |
| `packages[].desi` | The package's `desi`, else max(weight kg, L×W×H/3000 cm), minimum 0.1. Grams, pounds, ounces and inches are converted. |

`CreateShipmentResponse`:

| Getter | Returns |
|---|---|
| `isSuccessful()` | True only when the provider was confirmed. |
| `getShipmentId()` | Kargonomi shipment id. Set even when a later step failed, because the draft exists on Kargonomi. |
| `getTrackingNumber()` | The same Kargonomi shipment id. The courier's own code comes from `getTrackingStatus()`. |
| `getBarcode()` | `shipping_webservice_barcode` if the confirm/create answer had one, else null. |
| `getLabel()` | `Label` (binary PDF, `LabelFormat::PDF`, `shipmentId` set) or null when not ready. |
| `getTotalCharge()` / `getCurrency()` | Chosen offer's price (excluding VAT) / `TRY`. |
| `getShippingProviderId()` / `getShippingProviderName()` / `getShippingPrice()` | The chosen offer (`getShippingPrice()` is the raw text, e.g. `22.67 + KDV`). |
| `getOffers()` | Every offer: `{id, name, slug, price, amount}`. |
| `getMessage()` / `getCode()` | Failure reason / HTTP status of the last call. |

### updateShipment

`PATCH /shipments/{shipmentId}` with the same body and options as create. Only drafts can be changed. Response: `getShipmentId()`, `getShipment()`.

### getTrackingStatus

`GET /shipments/{id}`. Pass `shipmentId` or `trackingNumber`; both mean the Kargonomi shipment id, and `shipmentId` wins.

| Getter | Returns |
|---|---|
| `getTrackingInfo()` | `TrackingInfo`: `trackingNumber` = Kargonomi id, mapped `status`, `carrier` = `shipping_provider_name` (fallback `Kargonomi`), one event dated `updated_at`. |
| `getStatus()` / `getStatusName()` | Raw status / `status_label` or a Turkish label. |
| `getCarrierTrackingCode()` | `shipping_webservice_tracking_code`, else `shipping_webservice_barcode`, else null. |
| `getCarrierTrackingUrl()` | A courier tracking URL if the API sends one, else null. |
| `getCarrierBarcode()`, `getShippingProviderName()`, `getShippingProviderSlug()`, `getShipment()` | Raw fields. |

An unknown id answers 404 `No query results for model [App\Models\Shipment] …`. That becomes an unsuccessful response with that message.

### cancelShipment

`POST /shipments/cancel` with `{shipment_id}`. Pass `shipmentId` or `trackingNumber`. Kargonomi accepts it only within 36 hours and only in status `ready`; otherwise `isCancelled()` is false and `getMessage()` carries the reason.

### getBarcode

`GET /shipments/{id}/barcode?format=pdf`. `getLabel()` returns a `Label` with the binary PDF. Before the provider has booked the parcel, `isSuccessful()` is false, `isPending()` is true, and `getMessage()` returns the API message or `Etiket henüz hazır değil.`. `isPending()` is false only for 401/403.

### getWarehouses

`GET /warehouses`. `getWarehouses()` (rows), `getWarehouseOptions()` (`id => "name — district/province"`, e.g. `150008 => "Varsayılan Adres — Kestel/Bursa"`), `getMainWarehouseId()`.

### getPriceComparison / confirmShippingPrice

For a manual "choose a provider" flow: create a draft yourself, then `getPriceComparison(['shipmentId' => …])`. It returns `getOffers()` and `getCheapestOffer()`. Then call `confirmShippingPrice(['shipmentId' => …, 'shippingProviderId' => 7])`. Confirming `-1` (Otomatik) is refused locally.

### getStates / getCities

`getStates()` → `getStates()`, `getStateOptions()` (plate => name). `getCities(['stateId' => 34])` → `getCities()`, `getCityOptions()`, `findCityId('Kadıköy')`. Results come from the cache when one is set.

---

## Address resolution

- **Province → `buyer_state_id`.** Kargonomi's state id equals the plate code (verified for all 81 rows), so the driver resolves it locally (`Support\Provinces`) from `shipTo->city`, falling back to `shipTo->state`. Accepts old spellings (`Afyon`, `İçel`, `Urfa`, `Maraş`) and a plate given as text.
- **District → `buyer_city_id`.** `GET /cities/{plate}` returns Kargonomi's own ids, so the district is matched by name. Matching ignores case and Turkish letters (`İ/I/ı/i`, `ğ`, `ü`, `ş`, `ö`, `ç`, `â`, `î` are folded; punctuation becomes a space). The match is tried in this order: the district itself, the province name, `Merkez`, then `{province} Merkez`.
- If either cannot be matched, the response fails with `Kargonomi için il/ilçe bulunamadı: "…"` before any write.

## District cache

Pass a PSR-16 cache as `cache`. District lists are cached per province for 24h under `omniship_kargonomi_cities_{plate}`. The lists are the same for every account, so the key is not scoped to the token. Cache failures are not fatal.

## Status mapping

| Kargonomi `status` | Omniship `ShipmentStatus` |
|---|---|
| `draft`, `ready`, `webservice_order_creating`, `webservice_order_created` | `PRE_TRANSIT` |
| `webservice_checking_shipment`, `webservice_shipment_started` | `IN_TRANSIT` |
| `webservice_shipment_delivered` | `DELIVERED` |
| `webservice_shipment_returning` | `RETURNED` |
| `webservice_order_failed`, `webservice_shipment_not_delivered`, `webservice_shipment_missing` | `FAILURE` |
| `cancelled`, `request_for_cancellation` | `CANCELLED` |
| anything else | `UNKNOWN` |

## Errors

Kargonomi is a Laravel app. A 422 answers `{message, errors: {field: [msg]}}`, and 401/404 answer `{message}`. `getMessage()` returns the first field error, else `message`, else `error`. `getCode()` is the HTTP status. A non-JSON answer from a JSON endpoint throws `Omniship\Common\Exception\HttpException`, except during the label fetch. If a step after create throws, `createShipment()` returns a failed response that still carries the draft id.

## No sandbox

Kargonomi has no test environment. `testMode` is accepted for interface compatibility, but every request goes to production. Any `createShipment()` against a real token **books and bills a real shipment**.

## Gotchas

1. **The tracking number is the Kargonomi id.** Hosts store `getTrackingNumber()` and pass it back to tracking and cancel. The courier's code only exists after booking; read it from `getTrackingStatus()->getCarrierTrackingCode()`.
2. **Prices exclude VAT.** `"22.67 + KDV"` → `getTotalCharge()` 22.67.
3. **Offers can refuse.** A price such as `Hizmet Dışı Bölge` is not a number and is skipped. If nothing is priced, the response reads `Bu adrese teklif veren kargo firması yok (PTT Kargo: Hizmet Dışı Bölge; …).`, and the draft stays on Kargonomi.
4. **Undocumented envelopes.** Create, price comparison, tracking and label shapes are read leniently; see `AGENTS.md`.
5. **No COD.** The API has no cash-on-delivery fields.

## Testing

```bash
# From the omniship workspace root (mounts ../omniship for the path repository)
docker run --rm -v "$PWD":/app -w /app/omniship-kargonomi composer:2 composer install
docker run --rm -v "$PWD":/app -w /app/omniship-kargonomi composer:2 vendor/bin/pest
docker run --rm -v "$PWD":/app -w /app/omniship-kargonomi composer:2 vendor/bin/phpstan analyse
```

All HTTP is mocked: `tests/Helpers.php` provides the PSR-18 sequenced client, which captures every request, and an in-memory PSR-16 cache. `tests/Fixtures.php` holds the Kargonomi answer shapes.

## License

MIT
