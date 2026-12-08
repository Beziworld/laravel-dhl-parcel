<?php

declare(strict_types=1);

use Beziworld\DhlParcel\Data\Address;
use Beziworld\DhlParcel\Data\Piece;
use Beziworld\DhlParcel\Data\Shipment;
use Beziworld\DhlParcel\DhlParcelConfig;
use Beziworld\DhlParcel\Exceptions\ApiException;
use Beziworld\DhlParcel\Exceptions\InvalidConfiguration;
use Beziworld\DhlParcel\Facades\DhlParcel;
use Beziworld\DhlParcel\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function xmlOf(Request $request): DOMXPath
{
    $dom = new DOMDocument();
    $dom->loadXML($request->body());
    $xpath = new DOMXPath($dom);
    $xpath->registerNamespace('ns1', TestCase::ENDPOINT);

    return $xpath;
}

function text(DOMXPath $xpath, string $path): string
{
    return (string) $xpath->evaluate('string(' . $path . ')');
}

function shipment(string $reference = 'ORDER-1'): Shipment
{
    return new Shipment(
        receiver: new Address('Anna Odbiorca', '30-001', 'Kraków', 'Długa', '5', '3', 'Anna Odbiorca', '600 700 800', 'anna@example.com', addressType: 'C'),
        pieces: [new Piece(2.5, 30, 20, 10), new Piece(0.5, type: Piece::ENVELOPE)],
        content: 'Książki i dokumenty dla klienta ponad limit',
        reference: $reference,
        codAmount: 149.99,
        predeliveryInformation: true,
        extraServices: ['deliveryOnSaturday' => true],
    );
}

function createdResponse(string ...$ids): string
{
    $items = implode('', array_map(static fn(string $id): string => '<item><shipmentId>' . $id . '</shipmentId><created>2026-11-04</created><orderStatus>OK</orderStatus></item>', $ids));

    return TestCase::soap('<ns1:createShipmentsResponse><createShipmentsResult>' . $items . '</createShipmentsResult></ns1:createShipmentsResponse>');
}

it('creates a shipment with the configured shipper, payer and COD insurance', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response(createdResponse('90000000001'))]);

    $created = DhlParcel::createShipment(shipment());

    expect($created->shipmentId)->toBe('90000000001')
        ->and($created->orderStatus)->toBe('OK');

    Http::assertSent(function (Request $request): bool {
        $xml = xmlOf($request);
        $item = '/*/*/ns1:createShipments/shipments/item';

        return $request->hasHeader('SOAPAction', '"' . TestCase::ENDPOINT . '#createShipments"')
            && str_starts_with($request->header('Content-Type')[0], 'text/xml')
            && text($xml, '/*/*/ns1:createShipments/authData/username') === 'API_USER'
            && text($xml, '/*/*/ns1:createShipments/authData/password') === 'API_PASS'
            && text($xml, $item . '/shipper/name') === 'ACME Sp. z o.o.'
            && text($xml, $item . '/shipper/postalCode') === '00001'
            && text($xml, $item . '/shipper/contactPhone') === '+48500600700'
            && text($xml, $item . '/receiver/country') === 'PL'
            && text($xml, $item . '/receiver/addressType') === 'C'
            && text($xml, $item . '/receiver/postalCode') === '30001'
            && text($xml, $item . '/receiver/apartmentNumber') === '3'
            && $xml->evaluate('count(' . $item . '/pieceList/item)') === 2.0
            && text($xml, $item . '/pieceList/item[1]/length') === '30'
            && text($xml, $item . '/pieceList/item[1]/weight') === '2.5'
            && text($xml, $item . '/pieceList/item[2]/type') === 'ENVELOPE'
            && $xml->evaluate('count(' . $item . '/pieceList/item[2]/width)') === 0.0
            && text($xml, $item . '/payment/payerType') === 'SHIPPER'
            && text($xml, $item . '/payment/accountNumber') === '6000000'
            && text($xml, $item . '/payment/paymentMethod') === 'BANK_TRANSFER'
            && text($xml, $item . '/service/product') === 'AH'
            && text($xml, $item . '/service/collectOnDelivery') === 'true'
            && text($xml, $item . '/service/collectOnDeliveryValue') === '149.99'
            && text($xml, $item . '/service/insurance') === 'true'
            && text($xml, $item . '/service/insuranceValue') === '149.99'
            && text($xml, $item . '/service/predeliveryInformation') === 'true'
            && text($xml, $item . '/service/deliveryOnSaturday') === 'true'
            && $xml->evaluate('count(' . $item . '/service/proofOfDelivery)') === 0.0
            && mb_strlen(text($xml, $item . '/content')) === 30
            && text($xml, $item . '/reference') === 'ORDER-1'
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', text($xml, $item . '/shipmentDate')) === 1;
    });
});

it('splits batches into calls of three shipments', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::sequence()
        ->push(createdResponse('1', '2', '3'))
        ->push(createdResponse('4')),
    ]);

    $created = DhlParcel::createShipments([shipment('a'), shipment('b'), shipment('c'), shipment('d')]);

    expect(array_map(static fn($shipment): string => $shipment->shipmentId, $created))->toBe(['1', '2', '3', '4']);
    Http::assertSentCount(2);
});

it('requires a shipper when none is configured', function (): void {
    config()->set('dhl-parcel.shipper', []);
    app()->forgetInstance(DhlParcelConfig::class);
    app()->forgetInstance(Beziworld\DhlParcel\DhlParcelClient::class);
    DhlParcel::clearResolvedInstances();

    expect(DhlParcel::defaultShipper())->toBeNull()
        ->and(fn() => DhlParcel::createShipment(shipment()))->toThrow(InvalidConfiguration::class, 'shipper');
});

it('decodes labels and customs documents', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response(TestCase::soap('<ns1:getLabelsResponse><getLabelsResult><item><shipmentId>90000000001</shipmentId><labelType>BLP</labelType><labelName>90000000001.pdf</labelName><labelData>' . base64_encode('%PDF-label') . '</labelData><labelMimeType>application/pdf</labelMimeType><cn23Data>' . base64_encode('%PDF-cn23') . '</cn23Data></item></getLabelsResult></ns1:getLabelsResponse>'))]);

    $label = DhlParcel::label('90000000001', 'ZBLP');

    expect($label->content)->toBe('%PDF-label')
        ->and($label->mimeType)->toBe('application/pdf')
        ->and($label->fileName)->toBe('90000000001.pdf')
        ->and($label->cn23)->toBe('%PDF-cn23')
        ->and($label->proforma)->toBeNull();

    Http::assertSent(fn(Request $request): bool => text(xmlOf($request), '/*/*/ns1:getLabels/itemsToPrint/item/labelType') === 'ZBLP');
});

it('fails when no label is returned', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response(TestCase::soap('<ns1:getLabelsResponse><getLabelsResult/></ns1:getLabelsResponse>'))]);

    expect(fn() => DhlParcel::label('1'))->toThrow(ApiException::class, 'no label');
});

it('reads the tracking history', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response(TestCase::soap('<ns1:getTrackAndTraceInfoResponse><getTrackAndTraceInfoResult><shipmentId>90000000001</shipmentId><receivedBy>A. Odbiorca</receivedBy><events>'
        . '<item><status>SORT</status><description>przesyłka przyjęta w terminalu</description><terminal>Kraków</terminal><timestamp>2026-11-03 18:00:00</timestamp></item>'
        . '<item><status>DOR</status><description>przesyłka doręczona do odbiorcy</description><terminal>Kraków</terminal><timestamp>2026-11-04 11:30:00</timestamp></item>'
        . '</events></getTrackAndTraceInfoResult></ns1:getTrackAndTraceInfoResponse>'))]);

    $tracking = DhlParcel::tracking('90000000001');

    expect($tracking->isDelivered())->toBeTrue()
        ->and($tracking->events)->toHaveCount(2)
        ->and($tracking->latest()?->status)->toBe('DOR')
        ->and($tracking->latest()?->occurredAt?->toIso8601String())->toBe('2026-11-04T11:30:00+01:00')
        ->and($tracking->events[0]->terminal)->toBe('Kraków');
});

it('handles a single tracking event and no receiver', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response(TestCase::soap('<ns1:getTrackAndTraceInfoResponse><getTrackAndTraceInfoResult><shipmentId>1</shipmentId><receivedBy></receivedBy><events><item><status>LP</status><description>przesyłka dotarła do terminalu</description><timestamp>2026-11-03 18:00:00</timestamp></item></events></getTrackAndTraceInfoResult></ns1:getTrackAndTraceInfoResponse>'))]);

    $tracking = DhlParcel::tracking('1');

    expect($tracking->isDelivered())->toBeFalse()
        ->and($tracking->events)->toHaveCount(1)
        ->and($tracking->events[0]->terminal)->toBeNull();
});

it('books and cancels a courier and deletes shipments', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::sequence()
        ->push(TestCase::soap('<ns1:bookCourierResponse><bookCourierResult><item>ORD-1</item></bookCourierResult></ns1:bookCourierResponse>'))
        ->push(TestCase::soap('<ns1:cancelCourierBookingResponse><cancelCourierBookingResult><item><id>ORD-1</id><result>true</result><error></error></item></cancelCourierBookingResult></ns1:cancelCourierBookingResponse>'))
        ->push(TestCase::soap('<ns1:deleteShipmentsResponse><deleteShipmentsResult><item><id>1</id><result>true</result></item><item><id>2</id><result>false</result><error>Przesyłka została już odebrana</error></item></deleteShipmentsResult></ns1:deleteShipmentsResponse>')),
    ]);

    expect(DhlParcel::bookCourier('2026-11-05', '10:00', '15:00', ['1', '2'], 'Brama od podwórza'))->toBe(['ORD-1'])
        ->and(DhlParcel::cancelCourierBooking(['ORD-1']))->toBe(['ORD-1' => ['result' => true, 'error' => null]])
        ->and(DhlParcel::deleteShipments(['1', '2']))->toBe([
            '1' => ['result' => true, 'error' => null],
            '2' => ['result' => false, 'error' => 'Przesyłka została już odebrana'],
        ]);

    Http::assertSent(function (Request $request): bool {
        $xml = xmlOf($request);

        return text($xml, '/*/*/ns1:bookCourier/pickupDate') === '2026-11-05'
            && text($xml, '/*/*/ns1:bookCourier/pickupTimeFrom') === '10:00'
            && $xml->evaluate('count(/*/*/ns1:bookCourier/shipmentIdList/item)') === 2.0
            && text($xml, '/*/*/ns1:bookCourier/courierWithLabel') === 'false';
    });
});

it('finds service points and postal code services', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::sequence()
        ->push(TestCase::soap('<ns1:getNearestServicepointsResponse><getNearestServicepointsResult><points><item><type>POP</type><address><name>Żabka</name><postcode>30001</postcode><city>Kraków</city><street>Długa</street><houseNumber>5</houseNumber></address><description>Przy kasie</description><longitude>19.94</longitude><latitude>50.06</latitude><sap>1234567</sap><monOpen>06:00</monOpen><monClose>23:00</monClose><name>DHL POP Żabka</name></item></points><count>1</count></getNearestServicepointsResult></ns1:getNearestServicepointsResponse>'))
        ->push(TestCase::soap('<ns1:getPostalCodeServicesResponse><getPostalCodeServicesResult><domesticExpress9>false</domesticExpress9><domesticExpress12>true</domesticExpress12><exPickupFrom>09:00</exPickupFrom><exPickupTo>17:00</exPickupTo></getPostalCodeServicesResult></ns1:getPostalCodeServicesResponse>')),
    ]);

    $points = DhlParcel::servicePoints('30-001', 'Kraków', 3);
    $services = DhlParcel::postalCodeServices('30-001', '2026-11-05');

    expect($points)->toHaveCount(1)
        ->and($points[0]->sap)->toBe('1234567')
        ->and($points[0]->name)->toBe('DHL POP Żabka')
        ->and($points[0]->street)->toBe('Długa 5')
        ->and($points[0]->latitude)->toBe(50.06)
        ->and($points[0]->openingHours['mon'])->toBe(['open' => '06:00', 'close' => '23:00'])
        ->and($points[0]->openingHours['sun'])->toBe(['open' => null, 'close' => null])
        ->and($services['exPickupFrom'])->toBe('09:00');

    Http::assertSent(fn(Request $request): bool => text(xmlOf($request), '/*/*/ns1:getNearestServicepoints/structure/postcode') === '30001'
        && text(xmlOf($request), '/*/*/ns1:getNearestServicepoints/structure/radius') === '3');
});

it('prices a shipment', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response(TestCase::soap('<ns1:getPriceResponse><getPriceResult><price>18.5</price><fuelSurcharge>2.1</fuelSurcharge></getPriceResult></ns1:getPriceResponse>'))]);

    expect(DhlParcel::price(['service' => ['product' => 'AH']]))->toBe(['price' => 18.5, 'fuelSurcharge' => 2.1]);
});

it('turns SOAP faults, HTTP errors and connection failures into exceptions', function (): void {
    config()->set('dhl-parcel.retry.attempts', 1);

    Http::fake([TestCase::ENDPOINT => Http::sequence()
        ->push(TestCase::soap('<SOAP-ENV:Fault><faultcode>100</faultcode><faultstring>Nieprawidłowy kod pocztowy odbiorcy</faultstring></SOAP-ENV:Fault>'), 500)
        ->push('Bad gateway', 502)
        ->push(TestCase::soap('<ns1:getVersionResponse><getVersionResult>4.20.64</getVersionResult></ns1:getVersionResponse>'), 503),
    ]);

    try {
        DhlParcel::createShipment(shipment());
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->getMessage())->toBe('DHL24 createShipments failed: Nieprawidłowy kod pocztowy odbiorcy')
            ->and($exception->faultCode())->toBe('100')
            ->and($exception->operation())->toBe('createShipments')
            ->and($exception->httpStatus())->toBe(500);
    }

    expect(fn() => DhlParcel::call('getVersion'))->toThrow(ApiException::class, 'not valid XML')
        ->and(fn() => DhlParcel::call('getVersion'))->toThrow(ApiException::class, 'HTTP status 503');
});

it('reports connection failures', function (): void {
    Http::fake(fn() => throw new ConnectionException('timeout'));

    expect(fn() => DhlParcel::tracking('1'))->toThrow(ApiException::class, 'Could not connect to DHL24: timeout');
});

it('reads the configuration', function (): void {
    $config = DhlParcelConfig::fromArray(['username' => 'u', 'password' => 'p', 'sandbox' => 'false']);

    expect($config->endpoint())->toBe('https://dhl24.com.pl/webapi2/provider/service.html?ws=1')
        ->and($config->labelType)->toBe('BLP')
        ->and($config->shipper)->toBeNull()
        ->and(DhlParcel::config()->shipper?->city)->toBe('Warszawa')
        ->and(fn() => DhlParcelConfig::fromArray([]))->toThrow(InvalidConfiguration::class, 'DHL_PARCEL_USERNAME')
        ->and(fn() => DhlParcelConfig::fromArray(['username' => 'u']))->toThrow(InvalidConfiguration::class, 'DHL_PARCEL_PASSWORD');
});
