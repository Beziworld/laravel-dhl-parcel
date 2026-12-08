<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Testing;

use Beziworld\DhlParcel\DhlParcelConfig;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Test double for applications that use the DHL Parcel client.
 *
 * It works at the HTTP layer: it answers WebAPI2 SOAP calls on the sandbox
 * and production endpoints with canned SOAP envelopes chosen by operation,
 * so the real client, its envelopes and its data objects run unchanged while
 * no request leaves the test. Assertions inspect only the requests sent to
 * the DHL24 endpoints.
 */
final class DhlParcelFake
{
    public const string SHIPMENT_ID = '90000000001';

    public function __construct(private readonly HttpFactory $http) {}

    /**
     * Registers the canned responses.
     *
     * @param array<string, mixed> $responses Overrides keyed by operation name such as "getTrackAndTraceInfo".
     *        A string is the content of the SOAP body (e.g. "<ns1:getTrackAndTraceInfoResponse>...") or a whole
     *        envelope; a PromiseInterface, Response or Closure(Request) is used as it is.
     */
    public function fake(array $responses = []): self
    {
        $answer = static function (Request $request) use ($responses): mixed {
            $operation = self::operation($request);
            $response = $responses[$operation] ?? self::defaults()[$operation] ?? null;

            if ($response instanceof Closure) {
                $response = $response($request);
            }

            if ($response === null) {
                $response = self::envelope('<SOAP-ENV:Fault><faultcode>FAKE</faultcode><faultstring>No fake response for ' . $operation . '</faultstring></SOAP-ENV:Fault>');

                return HttpFactory::response($response, 500, ['Content-Type' => 'text/xml; charset=utf-8']);
            }

            if (is_string($response)) {
                return HttpFactory::response(str_contains($response, ':Envelope') ? $response : self::envelope($response), 200, ['Content-Type' => 'text/xml; charset=utf-8']);
            }

            return $response;
        };

        $this->http->fake([
            DhlParcelConfig::NAMESPACE_SANDBOX => $answer,
            DhlParcelConfig::NAMESPACE_PRODUCTION => $answer,
        ]);

        return $this;
    }

    /**
     * Asserts that at least one DHL24 request matched the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isNotEmpty(), 'No matching DHL24 request was sent.');
    }

    /**
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertNotSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isEmpty(), 'An unexpected DHL24 request was sent.');
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->recorded(), sprintf('Expected %d DHL24 requests, %d were sent.', $count, $this->recorded()->count()));
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    /**
     * Asserts that shipments were created, optionally matching the raw SOAP request body.
     *
     * @param (Closure(string): bool)|null $callback
     */
    public function assertShipmentCreated(?Closure $callback = null): void
    {
        $this->assertSent(static fn(Request $request): bool => self::operation($request) === 'createShipments'
            && ($callback === null || $callback($request->body())));
    }

    /**
     * Asserts that labels were requested, optionally for the given shipment id.
     */
    public function assertLabelRequested(?string $shipmentId = null): void
    {
        $this->assertSent(static fn(Request $request): bool => self::operation($request) === 'getLabels'
            && ($shipmentId === null || str_contains($request->body(), '<shipmentId>' . $shipmentId . '</shipmentId>')));
    }

    /**
     * Asserts that a courier pickup was booked.
     */
    public function assertPickupOrdered(): void
    {
        $this->assertSent(static fn(Request $request): bool => self::operation($request) === 'bookCourier');
    }

    /**
     * Requests sent to DHL24, optionally filtered by the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     * @return Collection<int, Request>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        $hosts = array_map(static fn(string $url): mixed => parse_url($url, PHP_URL_HOST), [DhlParcelConfig::NAMESPACE_SANDBOX, DhlParcelConfig::NAMESPACE_PRODUCTION]);

        return $this->http->recorded()
            ->map(static fn(array $pair): Request => $pair[0])
            ->filter(static fn(Request $request): bool => in_array(parse_url($request->url(), PHP_URL_HOST), $hosts, true)
                && ($callback === null || $callback($request)))
            ->values();
    }

    /**
     * WebAPI2 operation of a request, taken from the SOAPAction header.
     */
    public static function operation(Request $request): string
    {
        $action = trim($request->header('SOAPAction')[0] ?? '', '"');
        $position = strrpos($action, '#');

        return $position === false ? '' : substr($action, $position + 1);
    }

    private static function envelope(string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns1="'
            . DhlParcelConfig::NAMESPACE_SANDBOX . '"><SOAP-ENV:Body>' . $body . '</SOAP-ENV:Body></SOAP-ENV:Envelope>';
    }

    /**
     * @return array<string, string>
     */
    private static function defaults(): array
    {
        $id = self::SHIPMENT_ID;
        $pdf = base64_encode("%PDF-1.4\n% fake DHL label\n");

        return [
            'createShipments' => '<ns1:createShipmentsResponse><createShipmentsResult><item><shipmentId>' . $id . '</shipmentId><created>2026-11-04</created><orderStatus>OK</orderStatus></item></createShipmentsResult></ns1:createShipmentsResponse>',
            'getLabels' => '<ns1:getLabelsResponse><getLabelsResult><item><shipmentId>' . $id . '</shipmentId><labelType>BLP</labelType><labelName>' . $id . '.pdf</labelName><labelData>' . $pdf . '</labelData><labelMimeType>application/pdf</labelMimeType></item></getLabelsResult></ns1:getLabelsResponse>',
            'deleteShipments' => '<ns1:deleteShipmentsResponse><deleteShipmentsResult><item><id>' . $id . '</id><result>true</result><error></error></item></deleteShipmentsResult></ns1:deleteShipmentsResponse>',
            'getTrackAndTraceInfo' => '<ns1:getTrackAndTraceInfoResponse><getTrackAndTraceInfoResult><shipmentId>' . $id . '</shipmentId><receivedBy>A. Odbiorca</receivedBy><events>'
                . '<item><status>SORT</status><description>przesyłka przyjęta w terminalu</description><terminal>Kraków</terminal><timestamp>2026-11-04 18:00:00</timestamp></item>'
                . '<item><status>DOR</status><description>przesyłka doręczona do odbiorcy</description><terminal>Kraków</terminal><timestamp>2026-11-05 11:30:00</timestamp></item>'
                . '</events></getTrackAndTraceInfoResult></ns1:getTrackAndTraceInfoResponse>',
            'bookCourier' => '<ns1:bookCourierResponse><bookCourierResult><item>ORD-1</item></bookCourierResult></ns1:bookCourierResponse>',
            'cancelCourierBooking' => '<ns1:cancelCourierBookingResponse><cancelCourierBookingResult><item><id>ORD-1</id><result>true</result><error></error></item></cancelCourierBookingResult></ns1:cancelCourierBookingResponse>',
            'getPostalCodeServices' => '<ns1:getPostalCodeServicesResponse><getPostalCodeServicesResult><domesticExpress9>false</domesticExpress9><domesticExpress12>true</domesticExpress12><exPickupFrom>09:00</exPickupFrom><exPickupTo>17:00</exPickupTo></getPostalCodeServicesResult></ns1:getPostalCodeServicesResponse>',
            'getNearestServicepoints' => '<ns1:getNearestServicepointsResponse><getNearestServicepointsResult><points><item><type>POP</type><address><name>Żabka</name><postcode>30001</postcode><city>Kraków</city><street>Długa</street><houseNumber>5</houseNumber></address><description>Przy kasie</description><longitude>19.94</longitude><latitude>50.06</latitude><sap>1234567</sap><name>DHL POP Żabka</name></item></points><count>1</count></getNearestServicepointsResult></ns1:getNearestServicepointsResponse>',
            'getPrice' => '<ns1:getPriceResponse><getPriceResult><price>18.5</price><fuelSurcharge>2.1</fuelSurcharge></getPriceResult></ns1:getPriceResponse>',
            'getVersion' => '<ns1:getVersionResponse><getVersionResult>4.20.64</getVersionResult></ns1:getVersionResponse>',
        ];
    }
}
