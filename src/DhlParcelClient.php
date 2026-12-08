<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel;

use Beziworld\DhlParcel\Data\Address;
use Beziworld\DhlParcel\Data\CreatedShipment;
use Beziworld\DhlParcel\Data\Label;
use Beziworld\DhlParcel\Data\ServicePoint;
use Beziworld\DhlParcel\Data\Shipment;
use Beziworld\DhlParcel\Data\Tracking;
use Beziworld\DhlParcel\Data\TrackingEvent;
use Beziworld\DhlParcel\Exceptions\ApiException;
use Beziworld\DhlParcel\Exceptions\InvalidConfiguration;
use Beziworld\DhlParcel\Support\HttpLogger;
use Beziworld\DhlParcel\Support\Soap;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Psr\Log\LoggerInterface;

/**
 * DHL Parcel Polska DHL24 WebAPI2 client (SOAP, document/literal).
 *
 * Batch operations are limited by DHL to three items per call; the client
 * splits larger batches transparently. Only the read-only operations listed
 * in RETRYABLE_OPERATIONS are retried after transient failures; operations
 * that create, book, cancel or delete something (createShipments,
 * bookCourier, ...) have no idempotency key and are sent exactly once.
 */
final class DhlParcelClient
{
    public const int BATCH_LIMIT = 3;

    /**
     * Read-only operations that are safe to repeat after a connection error, HTTP 429 or a 5xx response.
     */
    public const array RETRYABLE_OPERATIONS = [
        'getVersion',
        'getLabels',
        'getTrackAndTraceInfo',
        'getPostalCodeServices',
        'getNearestServicepoints',
        'getPrice',
        'getMyShipments',
        'getMyShipmentsCount',
        'getPnp',
        'getShipmentScan',
    ];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly DhlParcelConfig $config,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function config(): DhlParcelConfig
    {
        return $this->config;
    }

    public function createShipment(Shipment $shipment): CreatedShipment
    {
        return $this->createShipments([$shipment])[0];
    }

    /**
     * @param list<Shipment> $shipments
     * @return list<CreatedShipment> In the order of the given shipments.
     */
    public function createShipments(array $shipments): array
    {
        $shipper = $this->config->shipper;
        $created = [];

        foreach (array_chunk($shipments, self::BATCH_LIMIT) as $chunk) {
            $items = array_map(function (Shipment $shipment) use ($shipper): array {
                $defaultShipper = $shipment->shipper ?? $shipper ?? throw InvalidConfiguration::missing('shipper', 'DHL_PARCEL_SHIPPER_*');

                return $shipment->toArray($defaultShipper, $this->config->accountNumber);
            }, $chunk);

            $result = $this->call('createShipments', ['shipments' => ['item' => $items]]);

            foreach (Soap::items($result['createShipmentsResult'] ?? null) as $item) {
                $created[] = CreatedShipment::fromArray($item);
            }
        }

        return $created;
    }

    /**
     * Label of one shipment, decoded.
     *
     * @param string|null $type BLP, LBLP, ZBLP, ZBLP300, LP or a QR type; the configured default when null.
     */
    public function label(string $shipmentId, ?string $type = null): Label
    {
        return $this->labels([$shipmentId], $type)[0] ?? throw new ApiException(sprintf('DHL24 returned no label for shipment %s.', $shipmentId), 'getLabels');
    }

    /**
     * @param list<string> $shipmentIds
     * @return list<Label>
     */
    public function labels(array $shipmentIds, ?string $type = null): array
    {
        $labels = [];
        $type ??= $this->config->labelType;

        foreach (array_chunk($shipmentIds, self::BATCH_LIMIT) as $chunk) {
            $result = $this->call('getLabels', ['itemsToPrint' => ['item' => array_map(
                static fn(string $id): array => ['labelType' => $type, 'shipmentId' => $id],
                $chunk,
            )]]);

            foreach (Soap::items($result['getLabelsResult'] ?? null) as $item) {
                $labels[] = Label::fromArray($item);
            }
        }

        return $labels;
    }

    /**
     * Deletes shipments that have not been handed over to the courier.
     *
     * @param list<string> $shipmentIds
     * @return array<string, array{result: bool, error: ?string}>
     */
    public function deleteShipments(array $shipmentIds): array
    {
        $results = [];

        foreach (array_chunk($shipmentIds, self::BATCH_LIMIT) as $chunk) {
            $results += self::notifications($this->call('deleteShipments', ['shipments' => ['item' => $chunk]])['deleteShipmentsResult'] ?? null);
        }

        return $results;
    }

    public function tracking(string $shipmentId): Tracking
    {
        $result = $this->call('getTrackAndTraceInfo', ['shipmentId' => $shipmentId]);
        $data = is_array($result['getTrackAndTraceInfoResult'] ?? null) ? $result['getTrackAndTraceInfoResult'] : [];

        return new Tracking(
            shipmentId: is_scalar($data['shipmentId'] ?? null) ? (string) $data['shipmentId'] : $shipmentId,
            receivedBy: is_string($data['receivedBy'] ?? null) && trim($data['receivedBy']) !== '' ? trim($data['receivedBy']) : null,
            events: array_map(TrackingEvent::fromArray(...), Soap::items($data['events'] ?? null)),
        );
    }

    /**
     * Books a courier pickup for created shipments and returns the pickup order numbers.
     *
     * @param list<string> $shipmentIds
     * @return list<string>
     */
    public function bookCourier(DateTimeInterface|string $date, string $from, string $to, array $shipmentIds, ?string $additionalInfo = null, bool $courierWithLabel = false): array
    {
        $result = $this->call('bookCourier', array_filter([
            'pickupDate' => CarbonImmutable::parse($date)->format('Y-m-d'),
            'pickupTimeFrom' => $from,
            'pickupTimeTo' => $to,
            'additionalInfo' => $additionalInfo !== null ? mb_substr($additionalInfo, 0, 50) : null,
            'shipmentIdList' => ['item' => $shipmentIds],
            'courierWithLabel' => $courierWithLabel,
        ], static fn(mixed $value): bool => $value !== null));

        return Soap::strings($result['bookCourierResult'] ?? null);
    }

    /**
     * @param list<string> $orderIds
     * @return array<string, array{result: bool, error: ?string}>
     */
    public function cancelCourierBooking(array $orderIds): array
    {
        return self::notifications($this->call('cancelCourierBooking', ['orders' => ['item' => $orderIds]])['cancelCourierBookingResult'] ?? null);
    }

    /**
     * Services and pickup windows available for a postal code on a date.
     *
     * @return array<array-key, mixed> domesticExpress9, domesticExpress12, deliveryEvening, exPickupFrom, exPickupTo, drPickupFrom, drPickupTo, ...
     */
    public function postalCodeServices(string $postalCode, DateTimeInterface|string $date): array
    {
        $result = $this->call('getPostalCodeServices', [
            'postCode' => preg_replace('/[\s-]/', '', $postalCode),
            'pickupDate' => CarbonImmutable::parse($date)->format('Y-m-d'),
        ]);

        return is_array($result['getPostalCodeServicesResult'] ?? null) ? $result['getPostalCodeServicesResult'] : [];
    }

    /**
     * Service points near a postal code, within the radius in kilometres.
     *
     * @return list<ServicePoint>
     */
    public function servicePoints(string $postalCode, ?string $city = null, int $radius = 5, string $country = 'PL'): array
    {
        $result = $this->call('getNearestServicepoints', ['structure' => array_filter([
            'country' => $country,
            'postcode' => preg_replace('/[\s-]/', '', $postalCode),
            'city' => $city,
            'radius' => $radius,
        ], static fn(mixed $value): bool => $value !== null)]);
        $data = is_array($result['getNearestServicepointsResult'] ?? null) ? $result['getNearestServicepointsResult'] : [];

        return array_map(ServicePoint::fromArray(...), Soap::items($data['points'] ?? null));
    }

    /**
     * Price of a shipment, using the raw GetPriceRequest structure.
     *
     * @param array<string, mixed> $shipment payment, shipper, receiver, service, pieceList (see the WebAPI2 documentation)
     * @return array{price: float, fuelSurcharge: float}
     */
    public function price(array $shipment): array
    {
        $result = $this->call('getPrice', ['shipment' => $shipment]);
        $data = is_array($result['getPriceResult'] ?? null) ? $result['getPriceResult'] : [];

        return [
            'price' => is_numeric($data['price'] ?? null) ? (float) $data['price'] : 0.0,
            'fuelSurcharge' => is_numeric($data['fuelSurcharge'] ?? null) ? (float) $data['fuelSurcharge'] : 0.0,
        ];
    }

    /**
     * Calls any WebAPI2 operation; authData is added automatically.
     *
     * @param array<string, mixed> $parameters
     * @return array<array-key, mixed> The content of the {operation}Response element.
     *
     * @throws ApiException
     */
    public function call(string $operation, array $parameters = []): array
    {
        $envelope = Soap::envelope($this->config->namespace(), $operation, [
            'authData' => ['username' => $this->config->username, 'password' => $this->config->password],
        ] + $parameters);

        $request = $this->http->createPendingRequest()
            ->timeout($this->config->timeout)
            ->withHeaders(['SOAPAction' => '"' . $this->config->namespace() . '#' . $operation . '"'])
            ->withBody($envelope, 'text/xml; charset=utf-8');

        if ($this->logger !== null) {
            $request->withMiddleware(HttpLogger::middleware($this->logger, 'DHL24'));
        }

        if (in_array($operation, self::RETRYABLE_OPERATIONS, true)) {
            $request = $this->config->retryPolicy()->apply($request);
        }

        try {
            $response = $request->post($this->config->endpoint());
        } catch (ConnectionException $exception) {
            throw ApiException::transport($operation, $exception);
        }

        $parsed = Soap::parse($response->body());

        if ($parsed['fault'] !== null) {
            throw ApiException::fault($operation, $parsed['fault']['code'], $parsed['fault']['message'], $response->status());
        }

        if (! $response->successful()) {
            throw ApiException::fault($operation, 'HTTP', sprintf('HTTP status %d', $response->status()), $response->status());
        }

        return $parsed['body'];
    }

    /**
     * Default shipper from the configuration, if defined.
     */
    public function defaultShipper(): ?Address
    {
        return $this->config->shipper;
    }

    /**
     * @return array<string, array{result: bool, error: ?string}>
     */
    private static function notifications(mixed $node): array
    {
        $results = [];

        foreach (Soap::items($node) as $item) {
            $id = is_scalar($item['id'] ?? null) ? (string) $item['id'] : '';
            $results[$id] = [
                'result' => in_array($item['result'] ?? null, ['true', '1', true], true),
                'error' => is_string($item['error'] ?? null) && $item['error'] !== '' ? $item['error'] : null,
            ];
        }

        return $results;
    }
}
