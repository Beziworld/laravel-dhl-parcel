<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Data;

/**
 * Tracking history of a shipment, in the order returned by DHL.
 */
final readonly class Tracking
{
    /**
     * @param list<TrackingEvent> $events
     */
    public function __construct(
        public string $shipmentId,
        public ?string $receivedBy,
        public array $events,
    ) {}

    public function latest(): ?TrackingEvent
    {
        $latest = null;

        foreach ($this->events as $event) {
            if ($latest === null || ($event->occurredAt !== null && ($latest->occurredAt === null || $event->occurredAt->greaterThanOrEqualTo($latest->occurredAt)))) {
                $latest = $event;
            }
        }

        return $latest;
    }

    /**
     * Whether DHL recorded who received the shipment, which happens on delivery.
     */
    public function isDelivered(): bool
    {
        return $this->receivedBy !== null;
    }
}
