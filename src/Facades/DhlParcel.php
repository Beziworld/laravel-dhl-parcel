<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Facades;

use Beziworld\DhlParcel\DhlParcelClient;
use Beziworld\DhlParcel\Testing\DhlParcelFake;
use Closure;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Beziworld\DhlParcel\Data\CreatedShipment createShipment(\Beziworld\DhlParcel\Data\Shipment $shipment)
 * @method static list<\Beziworld\DhlParcel\Data\CreatedShipment> createShipments(list<\Beziworld\DhlParcel\Data\Shipment> $shipments)
 * @method static \Beziworld\DhlParcel\Data\Label label(string $shipmentId, ?string $type = null)
 * @method static list<\Beziworld\DhlParcel\Data\Label> labels(list<string> $shipmentIds, ?string $type = null)
 * @method static array<string, array{result: bool, error: ?string}> deleteShipments(list<string> $shipmentIds)
 * @method static \Beziworld\DhlParcel\Data\Tracking tracking(string $shipmentId)
 * @method static list<string> bookCourier(\DateTimeInterface|string $date, string $from, string $to, list<string> $shipmentIds, ?string $additionalInfo = null, bool $courierWithLabel = false)
 * @method static array<string, array{result: bool, error: ?string}> cancelCourierBooking(list<string> $orderIds)
 * @method static array<array-key, mixed> postalCodeServices(string $postalCode, \DateTimeInterface|string $date)
 * @method static list<\Beziworld\DhlParcel\Data\ServicePoint> servicePoints(string $postalCode, ?string $city = null, int $radius = 5, string $country = 'PL')
 * @method static array{price: float, fuelSurcharge: float} price(array<string, mixed> $shipment)
 * @method static array<array-key, mixed> call(string $operation, array<string, mixed> $parameters = [])
 * @method static ?\Beziworld\DhlParcel\Data\Address defaultShipper()
 * @method static \Beziworld\DhlParcel\DhlParcelConfig config()
 *
 * @see DhlParcelClient
 */
final class DhlParcel extends Facade
{
    /**
     * Replaces DHL24 HTTP responses with canned ones for the current test.
     *
     * @param array<string, mixed> $responses Overrides keyed by an API path pattern, see DhlParcelFake::fake().
     */
    public static function fake(array $responses = []): DhlParcelFake
    {
        return self::testDouble()->fake($responses);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertSent(?Closure $callback = null): void
    {
        self::testDouble()->assertSent($callback);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertNotSent(?Closure $callback = null): void
    {
        self::testDouble()->assertNotSent($callback);
    }

    public static function assertSentCount(int $count): void
    {
        self::testDouble()->assertSentCount($count);
    }

    public static function assertNothingSent(): void
    {
        self::testDouble()->assertNothingSent();
    }

    /**
     * @param (Closure(string): bool)|null $callback Receives the raw SOAP request body.
     */
    public static function assertShipmentCreated(?Closure $callback = null): void
    {
        self::testDouble()->assertShipmentCreated($callback);
    }

    public static function assertLabelRequested(?string $shipmentId = null): void
    {
        self::testDouble()->assertLabelRequested($shipmentId);
    }

    public static function assertPickupOrdered(): void
    {
        self::testDouble()->assertPickupOrdered();
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     * @return \Illuminate\Support\Collection<int, \Illuminate\Http\Client\Request>
     */
    public static function recorded(?Closure $callback = null): \Illuminate\Support\Collection
    {
        return self::testDouble()->recorded($callback);
    }

    protected static function getFacadeAccessor(): string
    {
        return DhlParcelClient::class;
    }

    private static function testDouble(): DhlParcelFake
    {
        return new DhlParcelFake(static::getFacadeApplication()?->make(HttpFactory::class) ?? new HttpFactory());
    }
}
