<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Events;

use Beziworld\DhlParcel\Data\TrackingEvent;

/**
 * Dispatched by "dhl-parcel:track" when the latest track and trace event of a shipment has a new status code.
 *
 * The first sighting of a shipment is dispatched as well, with a null previous status.
 */
final readonly class ShipmentStatusChanged
{
    public function __construct(
        public string $trackingNumber,
        public TrackingEvent $event,
        public ?string $previousStatus,
    ) {}

    public function status(): string
    {
        return $this->event->status;
    }

    /**
     * Whether the latest event is the delivery to the receiver (status DOR).
     */
    public function isDelivered(): bool
    {
        return $this->event->status === 'DOR';
    }
}
