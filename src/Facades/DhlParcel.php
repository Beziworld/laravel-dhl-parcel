<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Facades;

use Beziworld\DhlParcel\DhlParcelClient;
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
    protected static function getFacadeAccessor(): string
    {
        return DhlParcelClient::class;
    }
}
