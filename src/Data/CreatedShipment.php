<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Data;

/**
 * Result of createShipments: the shipment id is the waybill number used for labels and tracking.
 */
final readonly class CreatedShipment
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $shipmentId,
        public ?string $created,
        public ?string $orderStatus,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            shipmentId: is_scalar($data['shipmentId'] ?? null) ? (string) $data['shipmentId'] : '',
            created: is_string($data['created'] ?? null) && $data['created'] !== '' ? $data['created'] : null,
            orderStatus: is_string($data['orderStatus'] ?? null) && $data['orderStatus'] !== '' ? $data['orderStatus'] : null,
            raw: $data,
        );
    }
}
