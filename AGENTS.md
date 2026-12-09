# Omniship Kargonomi: agent guide

Read this before changing the driver. It separates what was **verified against the live API** from what is **taken from the docs or assumed**. Before tightening any lenient parsing, check the docs at <https://app.kargonomi.com.tr/api-docs>; plain `curl` gets a 404 page there, so open them in a browser.

## Repository facts

- Package: `tcgunel/omniship-kargonomi`, namespace `Omniship\Kargonomi`.
- Carrier resolution is by convention: `Omniship::create('Kargonomi')` → `Omniship\Kargonomi\Carrier`.
- Sibling to mirror: `omniship-navlungo` (also an aggregator). The test helpers are copied from it.
- PHP 8.2+, PSR-12/PER-CS, `declare(strict_types=1)`, PHPStan level 8, Pest 3.
- Gates (from the omniship workspace root, which mounts `../omniship` for the path repository):
  `docker run --rm -v "$PWD":/app -w /app/omniship-kargonomi composer:2 vendor/bin/pest`
  and `… vendor/bin/phpstan analyse`.
- **Never call the live API from tests.** There is no sandbox: `createShipment()` bills the merchant's balance.

## API surface

Base `https://app.kargonomi.com.tr/api/v1`. Headers: `Authorization: Bearer <token>`, `Accept: application/json`. There is no test environment, so `testMode` is a no-op.

| Endpoint | Status | Notes |
|---|---|---|
| `GET /warehouses` | **verified** | `{"data":[{id, name, is_main, contact_name, contact_phone, state, city, address, …}]}`. `state` is the province, `city` the district. |
| `GET /states` | **verified** | 81 rows, `id` == plate code, plus `state_code` and `name`. The driver does not call it during create (`Support\Provinces`). |
| `GET /cities/{stateId}` | **verified** | `[{id, state_id, name}]`, Kargonomi's own district ids. The driver also accepts the list under `data`. |
| `POST /shipments` | docs | Body `{"shipment":{warehouse_id, buyer_name, buyer_email?, buyer_phone, buyer_address, buyer_state_id, buyer_city_id, packages:[{desi, content, barcode}]}}`. **Response envelope assumed**: id read from `data.shipment.id`, `shipment.id`, `data.id` or `id`. |
| `PATCH /shipments/{id}` | docs | Same body; drafts only. |
| `GET /shipment-price-comparison/{id}` | docs | Offers `{id, name, slug, price}`; `price` is text (`"22.67 + KDV"`, `"Hizmet Dışı Bölge"`); id -1 = Otomatik. **Envelope assumed**: `shipping_provider_with_price`, `data.shipping_provider_with_price`, `data` or top-level list. |
| `POST /confirm-shipping-price` | docs | Form data `shipment_id`, `shipping_provider_id`; books the provider and bills the balance. **Sent as `application/x-www-form-urlencoded`**, not multipart. A Laravel backend reads both, but this has not been confirmed live. |
| `GET /shipments/{id}` | 404 shape **verified**, 200 shape docs | Fields used: `id, status, status_label?, shipping_webservice_tracking_code, shipping_webservice_barcode, shipping_provider_name, shipping_provider_slug, updated_at`. Unknown id → 404 `{"message":"No query results for model [App\\Models\\Shipment] 1"}`. |
| `GET /shipments/{id}/barcode?format=pdf` | docs | Base64 PDF under an **undocumented key**. Accepted: raw `%PDF` body, a JSON string, or base64 at `data.barcode`, `data`, `barcode`, `pdf`, `content` (also `label`, `file`), with or without a `data:application/pdf;base64,` prefix. Only data that decodes to `%PDF…` counts. |
| `POST /shipments/cancel` | docs | `{shipment_id}` (sent as int when numeric). Only within 36h and only in status `ready`. |

Unverified guesses kept on purpose:

- `GetTrackingStatusResponse::getCarrierTrackingUrl()` looks for `shipping_webservice_tracking_url`, `shipping_tracking_url`, `tracking_url` and `tracking_link`. None is documented, so it normally returns null.
- Package `barcode` is derived from `referenceId`/`invoiceNumber` (`X`, or `X-1`, `X-2` …) and omitted without them. The docs list the field, but nobody has checked whether it is required or must be unique.
- A body with `success: false` or `status: false` is treated as a failure even on 2xx. This is defensive; it has not been observed.

## Statuses

`draft`, `ready`, `webservice_order_creating`, `webservice_order_created` → PRE_TRANSIT.
`webservice_checking_shipment`, `webservice_shipment_started` → IN_TRANSIT.
`webservice_shipment_delivered` → DELIVERED. `webservice_shipment_returning` → RETURNED.
`webservice_order_failed`, `webservice_shipment_not_delivered`, `webservice_shipment_missing` → FAILURE.
`cancelled`, `request_for_cancellation` → CANCELLED. Anything else → UNKNOWN. The Turkish labels are in `Support\StatusMap`; they are used only when the API sends no `status_label`.

The API exposes no event history. Tracking synthesises one event dated `updated_at`.

## Errors

Laravel style. A 422 answers `{message, errors:{field:[msg]}}`, and 401/404 answer `{message}`. `Support\ErrorMessage` returns the first field error, else `message`, else `error`.

## Design decisions in this driver

- **One-call booking.** `CreateShipmentRequest::send()` runs warehouse lookup (only when `warehouseId` is 0), district lookup, create, price comparison, confirm and a best-effort label fetch. Every failure becomes an unsuccessful `CreateShipmentResponse` with a Turkish message; nothing throws after the draft exists (`HttpException` is caught and the draft id is kept).
- **The host contract (KolaySiparis `OmnishipProvider`).** `getTrackingNumber()` and `getShipmentId()` on create **always** return the Kargonomi shipment id. The host stores it and passes it back as `trackingNumber` to tracking and cancel. The courier's code is exposed only on tracking as `getCarrierTrackingCode()` / `getCarrierTrackingUrl()`, mirroring navlungo. The courier name goes into `TrackingInfo::$carrier`.
- **Labels are binary.** `Label::$content` holds the raw PDF, as in navlungo's `GetBarcodeResponse`. A host that stores labels in a utf8 column must base64 the content itself.
- **COD is refused locally.** The API has no COD fields. `cashOnDelivery` truthy → `Kargonomi kapıda ödemeli gönderi desteklemiyor.`, with no HTTP request.
- **Offer choice.** `shippingProviderId = -1` picks the cheapest offer with a numeric price, skipping id -1 (Otomatik, its price is a summary rather than a provider). A concrete id must be present and numerically priced, otherwise the booking fails with the provider's own price text.
- **Province ids are local.** `Support\Provinces` maps names to plate codes, Turkish-insensitively, with aliases. This saves one request per shipment; the ids were verified against `/states`.
- **District matching.** `Support\Districts::match()` tries the district, then the province name, then `Merkez`, then `{province} Merkez`, all through `Support\Turkish::fold()`.
- **Cache.** `cache` (PSR-16) stores the district list per province for 24h under `omniship_kargonomi_cities_{plate}`. The key is not token-scoped because the lists are global.
- **getData() may do HTTP.** For create and update, building the payload resolves the warehouse and the district through GET requests, so `getData()` is not side-effect free.

## Testing

- `tests/Helpers.php`: PSR-18 sequenced mock client (captures requests; repeats the last response once the list runs out), PSR-17 mocks, in-memory PSR-16 cache.
- `tests/Fixtures.php`: answer shapes and the `kgRequest()` builder.
- `tests/Support/SupportTest.php` covers the pure normalisers. `tests/Message/*` covers each request's URL, method, body and response parsing.
