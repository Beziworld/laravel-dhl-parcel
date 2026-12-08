# Laravel DHL Parcel

[![tests](https://github.com/beziworld/laravel-dhl-parcel/actions/workflows/tests.yml/badge.svg)](https://github.com/beziworld/laravel-dhl-parcel/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/beziworld/laravel-dhl-parcel.svg)](https://packagist.org/packages/beziworld/laravel-dhl-parcel)
[![License](https://img.shields.io/packagist/l/beziworld/laravel-dhl-parcel.svg)](LICENSE.md)

[DHL Parcel Polska](https://www.dhl.com/pl-pl/home/dhl-parcel.html) DHL24 WebAPI2 client for Laravel:

- shipments (domestic, express 9/12, evening, service point, international) with COD, insurance and extra services
- labels (PDF for label printers or A4, ZPL 203/300 dpi), customs documents
- courier booking and cancellation, shipment deletion
- tracking, service points, postal code services and prices
- SOAP without `ext-soap`: requests go through the Laravel HTTP client, so they can be faked in tests

[Polska wersja dokumentacji](README.pl.md)

## Installation

```bash
composer require beziworld/laravel-dhl-parcel
php artisan vendor:publish --tag=dhl-parcel-config   # optional
```

```dotenv
DHL_PARCEL_USERNAME=...           # WebAPI login issued by DHL
DHL_PARCEL_PASSWORD=...
DHL_PARCEL_ACCOUNT_NUMBER=6000000 # SAP number of the paying account
DHL_PARCEL_SANDBOX=false          # true = sandbox.dhl24.com.pl (separate credentials)
DHL_PARCEL_LABEL_TYPE=BLP         # BLP | LBLP (A4) | ZBLP | ZBLP300 | LP

DHL_PARCEL_SHIPPER_NAME="ACME Sp. z o.o."
DHL_PARCEL_SHIPPER_POSTAL_CODE=00-001
DHL_PARCEL_SHIPPER_CITY=Warszawa
DHL_PARCEL_SHIPPER_STREET=Prosta
DHL_PARCEL_SHIPPER_HOUSE_NUMBER=1
DHL_PARCEL_SHIPPER_PHONE=500600700
DHL_PARCEL_SHIPPER_EMAIL=shop@acme.pl
```

Access to WebAPI2 is granted by DHL Parcel Polska on request (DHL24 contact form, "WebAPI - uzyskanie dostępu").

## Create a shipment and print the label

```php
use Beziworld\DhlParcel\Data\Address;
use Beziworld\DhlParcel\Data\Piece;
use Beziworld\DhlParcel\Data\Shipment;
use Beziworld\DhlParcel\Facades\DhlParcel;

$created = DhlParcel::createShipment(new Shipment(
    receiver: new Address('Anna Kowalska', '30-001', 'Kraków', 'Długa', '5', apartmentNumber: '3',
        contactPhone: '600700800', contactEmail: 'anna@example.com', addressType: 'C'),
    pieces: [new Piece(weight: 2.5, length: 30, width: 20, height: 10)],
    content: 'Books',
    reference: 'ORDER-1',
    codAmount: 149.99,              // insured for the same amount unless insuredValue is given
    predeliveryInformation: true,
));

$label = DhlParcel::label($created->shipmentId);   // Label: content (binary), mimeType, fileName
Storage::put("labels/{$created->shipmentId}.pdf", $label->content);
```

Products: `AH` (domestic, default), `09`, `12`, `DW` (evening), `SP` (service point, with `servicePointAccountNumber`),
`EK` (Connect), `PI` (International), `PR` (Premium). Other `ServiceDefinition` flags go to `extraServices`, for
example `['deliveryOnSaturday' => true]`. `createShipments()` accepts any number of shipments and sends them in calls of
three, the DHL limit.

## Courier, tracking and more

```php
$orders = DhlParcel::bookCourier('2026-11-05', '10:00', '15:00', [$created->shipmentId]);
DhlParcel::cancelCourierBooking($orders);

$tracking = DhlParcel::tracking($created->shipmentId);
$tracking->latest()?->status;      // DHL status code
$tracking->latest()?->description;
$tracking->isDelivered();          // true once DHL records who received the shipment

DhlParcel::servicePoints('30-001', 'Kraków', radius: 3);   // list<ServicePoint>: sap, address, hours
DhlParcel::postalCodeServices('30-001', '2026-11-05');      // pickup windows, express availability
DhlParcel::deleteShipments([$created->shipmentId]);         // ['9000...' => ['result' => true, 'error' => null]]
DhlParcel::call('getVersion');   // any operation
```

## Status tracking

DHL24 has no status webhook, so `dhl-parcel:track` polls track and trace and dispatches `ShipmentStatusChanged`
whenever the latest event of a shipment has a new status code (the first check of a shipment dispatches too). The last
seen status is kept in the cache (`DHL_PARCEL_TRACKING_CACHE_STORE`, `DHL_PARCEL_TRACKING_TTL` seconds, 30 days by
default). An error for one shipment is reported and the others are still checked; the command then exits with a
failure code.

```bash
php artisan dhl-parcel:track 90000000001 90000000002
```

Without arguments the command tracks the numbers returned by a resolver configured in `dhl-parcel.tracking.resolver`
(an invokable class resolved from the container):

```php
// config/dhl-parcel.php: 'tracking' => ['resolver' => App\Shipping\UndeliveredDhlShipments::class, ...],
final class UndeliveredDhlShipments
{
    public function __invoke(): iterable
    {
        return Order::query()->whereNotNull('dhl_shipment_id')->whereNull('delivered_at')
            ->where('shipped_at', '>=', now()->subDays(30))->pluck('dhl_shipment_id');
    }
}

// routes/console.php
Schedule::command('dhl-parcel:track')->everyThirtyMinutes()->withoutOverlapping();

// a listener
Event::listen(function (Beziworld\DhlParcel\Events\ShipmentStatusChanged $event) {
    if ($event->isDelivered()) {   // status DOR
        Order::where('dhl_shipment_id', $event->trackingNumber)->update(['delivered_at' => $event->event->occurredAt]);
    }
});
```

## Testing your application

`DhlParcel::fake()` answers WebAPI2 calls with canned SOAP envelopes chosen by operation, so the real client and data
objects run in your tests without network access. Assertions see only requests sent to DHL24.

```php
use Beziworld\DhlParcel\Facades\DhlParcel;

DhlParcel::fake();   // shipment 90000000001, PDF label, delivered tracking, courier booking ORD-1
DhlParcel::fake(['getTrackAndTraceInfo' => '<ns1:getTrackAndTraceInfoResponse>...</ns1:getTrackAndTraceInfoResponse>']);

$this->post('/orders/1001/ship');

DhlParcel::assertShipmentCreated(fn (string $soapBody) => str_contains($soapBody, 'ORDER-1001'));
DhlParcel::assertLabelRequested('90000000001');
DhlParcel::assertPickupOrdered();
DhlParcel::assertSentCount(3);
DhlParcel::assertNothingSent();
```

## Reliability and diagnostics

- **Retries:** connection errors, HTTP 429 and 5xx responses of read-only operations (labels, track and trace, postal
  code services, service points, prices) are retried with an exponential delay (`DHL_PARCEL_RETRY_ATTEMPTS=3`,
  `DHL_PARCEL_RETRY_SLEEP=200` ms, `1` disables it). SOAP faults are answers, not transient failures, and are not
  repeated. `createShipments`, `bookCourier`, `cancelCourierBooking` and `deleteShipments` are never retried.
- **Logging:** set `DHL_PARCEL_LOG_CHANNEL` to a log channel to record the method, URL, status and duration of every
  request. SOAP bodies (which carry the credentials), headers and responses are never logged.
- **Health check:** `php artisan dhl-parcel:ping` verifies the credentials with a read-only lookup of the services
  available for the sender postal code.
- **About:** `php artisan about` shows the environment, whether credentials are set, the tracking resolver and the log
  channel.

## Errors

DHL reports errors as SOAP faults with a readable message, thrown as `ApiException` (`operation()`, `faultCode()`,
`httpStatus()`). Connection failures are thrown as `ApiException` too, and missing credentials as
`InvalidConfiguration`. Shipment creation is never retried automatically.

## Development

```bash
composer install
composer ci   # pint --test, phpstan (level 8), pest
```

## Author

Created and maintained by **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu).

- E-mail: [biuro@beziworld.eu](mailto:biuro@beziworld.eu)
- Issues: [GitHub issues](https://github.com/beziworld/laravel-dhl-parcel/issues)

Need a shipping integration for your shop? Get in touch through [beziworld.eu](https://beziworld.eu).

### Other packages by the author

[laravel-inpost](https://github.com/beziworld/laravel-inpost) ·
[laravel-dpd](https://github.com/beziworld/laravel-dpd) ·
[laravel-orlen-paczka](https://github.com/beziworld/laravel-orlen-paczka) ·
[laravel-furgonetka](https://github.com/beziworld/laravel-furgonetka) ·
[laravel-apaczka](https://github.com/beziworld/laravel-apaczka)

## License

MIT. See [LICENSE.md](LICENSE.md). This package is not affiliated with DHL.
