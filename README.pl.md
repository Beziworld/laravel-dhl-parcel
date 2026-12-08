# Laravel DHL Parcel

[![tests](https://github.com/beziworld/laravel-dhl-parcel/actions/workflows/tests.yml/badge.svg)](https://github.com/beziworld/laravel-dhl-parcel/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/beziworld/laravel-dhl-parcel.svg)](https://packagist.org/packages/beziworld/laravel-dhl-parcel)
[![License](https://img.shields.io/packagist/l/beziworld/laravel-dhl-parcel.svg)](LICENSE.md)

Klient DHL24 WebAPI2 (DHL Parcel Polska) dla Laravela:

- przesyłki (krajowe, ekspres 9/12, wieczorne, do punktu, międzynarodowe) z pobraniem, ubezpieczeniem i usługami dodatkowymi
- etykiety (PDF na drukarkę etykiet lub A4, ZPL 203/300 dpi), dokumenty celne
- zamawianie i anulowanie kuriera, usuwanie przesyłek
- śledzenie, punkty DHL, usługi dla kodu pocztowego i wycena
- SOAP bez `ext-soap`: żądania idą przez klienta HTTP Laravela, więc można je symulować w testach

[English documentation](README.md)

## Instalacja

```bash
composer require beziworld/laravel-dhl-parcel
php artisan vendor:publish --tag=dhl-parcel-config   # opcjonalnie
```

```dotenv
DHL_PARCEL_USERNAME=...           # login WebAPI nadany przez DHL
DHL_PARCEL_PASSWORD=...
DHL_PARCEL_ACCOUNT_NUMBER=6000000 # numer SAP płatnika
DHL_PARCEL_SANDBOX=false          # true = sandbox.dhl24.com.pl (osobne dane dostępowe)
DHL_PARCEL_LABEL_TYPE=BLP         # BLP | LBLP (A4) | ZBLP | ZBLP300 | LP

DHL_PARCEL_SHIPPER_NAME="ACME Sp. z o.o."
DHL_PARCEL_SHIPPER_POSTAL_CODE=00-001
DHL_PARCEL_SHIPPER_CITY=Warszawa
DHL_PARCEL_SHIPPER_STREET=Prosta
DHL_PARCEL_SHIPPER_HOUSE_NUMBER=1
DHL_PARCEL_SHIPPER_PHONE=500600700
DHL_PARCEL_SHIPPER_EMAIL=sklep@acme.pl
```

Dostęp do WebAPI2 przyznaje DHL Parcel Polska na wniosek (formularz kontaktowy DHL24, „WebAPI - uzyskanie dostępu”).

## Nadanie przesyłki i etykieta

```php
use Beziworld\DhlParcel\Data\Address;
use Beziworld\DhlParcel\Data\Piece;
use Beziworld\DhlParcel\Data\Shipment;
use Beziworld\DhlParcel\Facades\DhlParcel;

$created = DhlParcel::createShipment(new Shipment(
    receiver: new Address('Anna Kowalska', '30-001', 'Kraków', 'Długa', '5', apartmentNumber: '3',
        contactPhone: '600700800', contactEmail: 'anna@example.com', addressType: 'C'),
    pieces: [new Piece(weight: 2.5, length: 30, width: 20, height: 10)],
    content: 'Książki',
    reference: 'ZAMOWIENIE-1',
    codAmount: 149.99,              // ubezpieczenie na tę samą kwotę, jeśli nie podasz insuredValue
    predeliveryInformation: true,
));

$label = DhlParcel::label($created->shipmentId);   // Label: content (binarnie), mimeType, fileName
Storage::put("etykiety/{$created->shipmentId}.pdf", $label->content);
```

Produkty: `AH` (krajowa, domyślnie), `09`, `12`, `DW` (wieczorna), `SP` (do punktu, z `servicePointAccountNumber`),
`EK` (Connect), `PI` (International), `PR` (Premium). Pozostałe flagi `ServiceDefinition` przekazujesz w `extraServices`,
np. `['deliveryOnSaturday' => true]`. `createShipments()` przyjmuje dowolną liczbę przesyłek i wysyła je po trzy,
zgodnie z limitem DHL.

## Kurier, śledzenie i inne

```php
$orders = DhlParcel::bookCourier('2026-11-05', '10:00', '15:00', [$created->shipmentId]);
DhlParcel::cancelCourierBooking($orders);

$tracking = DhlParcel::tracking($created->shipmentId);
$tracking->latest()?->status;      // kod statusu DHL
$tracking->latest()?->description;
$tracking->isDelivered();          // true, gdy DHL zapisze, kto odebrał przesyłkę

DhlParcel::servicePoints('30-001', 'Kraków', radius: 3);   // list<ServicePoint>: sap, adres, godziny
DhlParcel::postalCodeServices('30-001', '2026-11-05');      // okna odbioru, dostępność ekspresu
DhlParcel::deleteShipments([$created->shipmentId]);         // ['9000...' => ['result' => true, 'error' => null]]
DhlParcel::call('getVersion');   // dowolna operacja
```

## Śledzenie statusów

DHL24 nie wysyła webhooków ze statusami, więc `dhl-parcel:track` odpytuje track and trace i wysyła event
`ShipmentStatusChanged`, gdy ostatnie zdarzenie przesyłki ma nowy kod statusu (pierwsze sprawdzenie numeru też wysyła
event). Ostatnio widziany status jest trzymany w cache (`DHL_PARCEL_TRACKING_CACHE_STORE`, `DHL_PARCEL_TRACKING_TTL`
w sekundach, domyślnie 30 dni). Błąd jednego numeru jest raportowany, a pozostałe są sprawdzane dalej; komenda kończy
się wtedy kodem błędu.

```bash
php artisan dhl-parcel:track 90000000001 90000000002
```

Bez argumentów komenda śledzi numery zwrócone przez resolver ustawiony w `dhl-parcel.tracking.resolver` (klasa
wywoływalna rozwiązywana z kontenera):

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
```

## Testy w aplikacji

`DhlParcel::fake()` odpowiada na wywołania WebAPI2 przygotowanymi kopertami SOAP dobranymi według operacji, więc
w testach działa prawdziwy klient i obiekty danych, bez połączenia z siecią. Asercje widzą tylko zapytania do DHL24.

```php
use Beziworld\DhlParcel\Facades\DhlParcel;

DhlParcel::fake();   // przesyłka 90000000001, etykieta PDF, doręczenie, zamówienie kuriera ORD-1
DhlParcel::fake(['getTrackAndTraceInfo' => '<ns1:getTrackAndTraceInfoResponse>...</ns1:getTrackAndTraceInfoResponse>']);

DhlParcel::assertShipmentCreated(fn (string $soapBody) => str_contains($soapBody, 'ORDER-1001'));
DhlParcel::assertLabelRequested('90000000001');
DhlParcel::assertPickupOrdered();
DhlParcel::assertNothingSent();
```

## Niezawodność i diagnostyka

- **Ponawianie:** błędy połączenia, HTTP 429 i 5xx operacji tylko do odczytu (etykiety, śledzenie, usługi dla kodu
  pocztowego, punkty, ceny) są ponawiane z rosnącym opóźnieniem (`DHL_PARCEL_RETRY_ATTEMPTS=3`,
  `DHL_PARCEL_RETRY_SLEEP=200` ms, `1` wyłącza). Błędy SOAP (Fault) są odpowiedzią usługi i nie są ponawiane.
  `createShipments`, `bookCourier`, `cancelCourierBooking` i `deleteShipments` nigdy nie są ponawiane.
- **Logi:** `DHL_PARCEL_LOG_CHANNEL` wskazuje kanał logów, do którego trafia metoda, URL, status i czas każdego
  zapytania. Treść SOAP (z danymi dostępowymi), nagłówki i odpowiedzi nigdy nie są logowane.
- **Sprawdzenie połączenia:** `php artisan dhl-parcel:ping` weryfikuje dane dostępowe zapytaniem o usługi dla kodu
  pocztowego nadawcy, tylko do odczytu.
- **About:** `php artisan about` pokazuje środowisko, obecność danych dostępowych, resolver śledzenia i kanał logów.

## Błędy

DHL zgłasza błędy jako SOAP fault z czytelnym komunikatem, rzucany jako `ApiException` (`operation()`, `faultCode()`,
`httpStatus()`). Błędy połączenia również trafiają do `ApiException`, a brak danych dostępowych do
`InvalidConfiguration`. Tworzenie przesyłek nigdy nie jest automatycznie ponawiane.

## Rozwój

```bash
composer install
composer ci   # pint --test, phpstan (poziom 8), pest
```

## Autor

Pakiet tworzy i rozwija **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu), [biuro@beziworld.eu](mailto:biuro@beziworld.eu).
Potrzebujesz integracji wysyłek dla swojego sklepu? Zapraszam do kontaktu przez [beziworld.eu](https://beziworld.eu).

## Licencja

MIT. Pakiet nie jest powiązany z DHL.
