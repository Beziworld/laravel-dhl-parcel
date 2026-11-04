<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Data;

/**
 * DHL service point (POP, parcel locker). Pass $sap as Shipment::$servicePointAccountNumber.
 */
final readonly class ServicePoint
{
    /**
     * @param array<string, array{open: ?string, close: ?string}> $openingHours Keyed by mon..sun.
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $sap,
        public ?string $name,
        public ?string $type,
        public ?string $street,
        public ?string $postcode,
        public ?string $city,
        public ?float $latitude,
        public ?float $longitude,
        public ?string $description,
        public array $openingHours,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $address = is_array($data['address'] ?? null) ? $data['address'] : [];
        $string = static fn(array $source, string $key): ?string => is_scalar($source[$key] ?? null) && trim((string) $source[$key]) !== '' ? trim((string) $source[$key]) : null;
        $street = trim(implode(' ', array_filter([$string($address, 'street'), $string($address, 'houseNumber')], static fn(?string $part): bool => $part !== null)));
        $hours = [];

        foreach (['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as $day) {
            $hours[$day] = ['open' => $string($data, $day . 'Open'), 'close' => $string($data, $day . 'Close')];
        }

        return new self(
            sap: $string($data, 'sap') ?? '',
            name: $string($data, 'name') ?? $string($address, 'name'),
            type: $string($data, 'type'),
            street: $street !== '' ? $street : null,
            postcode: $string($address, 'postcode'),
            city: $string($address, 'city'),
            latitude: is_numeric($data['latitude'] ?? null) ? (float) $data['latitude'] : null,
            longitude: is_numeric($data['longitude'] ?? null) ? (float) $data['longitude'] : null,
            description: $string($data, 'description'),
            openingHours: $hours,
            raw: $data,
        );
    }
}
