<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Data;

/**
 * Shipper or receiver address.
 *
 * Postal codes are sent without the dash. $addressType is "B" (business)
 * or "C" (consumer) and applies to receivers only.
 */
final readonly class Address
{
    public function __construct(
        public string $name,
        public string $postalCode,
        public string $city,
        public string $street,
        public string $houseNumber,
        public ?string $apartmentNumber = null,
        public ?string $contactPerson = null,
        public ?string $contactPhone = null,
        public ?string $contactEmail = null,
        public string $country = 'PL',
        public ?string $addressType = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public function toShipper(): array
    {
        return array_filter([
            'name' => $this->name,
            'postalCode' => self::postalCode($this->postalCode),
            'city' => $this->city,
            'street' => $this->street,
            'houseNumber' => $this->houseNumber,
            'apartmentNumber' => $this->apartmentNumber,
            'contactPerson' => $this->contactPerson,
            'contactPhone' => $this->contactPhone !== null ? self::phone($this->contactPhone) : null,
            'contactEmail' => $this->contactEmail,
        ], static fn(?string $value): bool => $value !== null && $value !== '');
    }

    /**
     * @return array<string, string>
     */
    public function toReceiver(): array
    {
        return ['country' => strtoupper($this->country)]
            + array_filter(['addressType' => $this->addressType], static fn(?string $value): bool => $value !== null)
            + $this->toShipper();
    }

    private static function postalCode(string $postalCode): string
    {
        return preg_replace('/[\s-]/', '', $postalCode) ?? $postalCode;
    }

    private static function phone(string $phone): string
    {
        return preg_replace('/[^\d+]/', '', $phone) ?? $phone;
    }
}
