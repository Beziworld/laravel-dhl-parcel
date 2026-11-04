<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Data;

use DateTimeInterface;

/**
 * Shipment created with createShipments.
 *
 * Products: AH domestic parcel, 09 and 12 (delivery by 9:00 / 12:00), DW
 * evening delivery, SP delivery to a service point (set
 * $servicePointAccountNumber), EK Connect, PI International, PR Premium.
 * DHL requires insurance covering the cash on delivery amount, so the
 * insured value defaults to the COD value.
 */
final readonly class Shipment
{
    /**
     * @param list<Piece> $pieces
     * @param array<string, bool|string|float> $extraServices Raw ServiceDefinition flags, e.g. ['deliveryOnSaturday' => true].
     */
    public function __construct(
        public Address $receiver,
        public array $pieces,
        public string $content,
        public string $product = 'AH',
        public ?Address $shipper = null,
        public ?DateTimeInterface $shipmentDate = null,
        public ?string $reference = null,
        public ?string $comment = null,
        public ?float $codAmount = null,
        public ?float $insuredValue = null,
        public bool $predeliveryInformation = false,
        public bool $proofOfDelivery = false,
        public ?string $returnOnDeliveryReference = null,
        public ?int $servicePointAccountNumber = null,
        public ?string $payerType = 'SHIPPER',
        public ?string $costsCenter = null,
        public array $extraServices = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(Address $defaultShipper, ?string $accountNumber): array
    {
        $insured = $this->insuredValue ?? $this->codAmount;

        $service = array_filter([
            'product' => $this->product,
            'collectOnDelivery' => $this->codAmount !== null ? true : null,
            'collectOnDeliveryValue' => $this->codAmount !== null ? round($this->codAmount, 2) : null,
            'collectOnDeliveryForm' => $this->codAmount !== null ? 'BANK_TRANSFER' : null,
            'collectOnDeliveryReference' => $this->codAmount !== null ? $this->reference : null,
            'insurance' => $insured !== null ? true : null,
            'insuranceValue' => $insured !== null ? round($insured, 2) : null,
            'predeliveryInformation' => $this->predeliveryInformation ? true : null,
            'proofOfDelivery' => $this->proofOfDelivery ? true : null,
            'returnOnDelivery' => $this->returnOnDeliveryReference !== null ? true : null,
            'returnOnDeliveryReference' => $this->returnOnDeliveryReference,
        ], static fn(mixed $value): bool => $value !== null) + $this->extraServices;

        return array_filter([
            'shipper' => ($this->shipper ?? $defaultShipper)->toShipper(),
            'receiver' => $this->receiver->toReceiver(),
            'pieceList' => ['item' => array_map(static fn(Piece $piece): array => $piece->toArray(), $this->pieces)],
            'payment' => array_filter([
                'paymentMethod' => 'BANK_TRANSFER',
                'payerType' => $this->payerType,
                'accountNumber' => $accountNumber,
                'costsCenter' => $this->costsCenter,
            ], static fn(?string $value): bool => $value !== null),
            'service' => $service,
            'shipmentDate' => ($this->shipmentDate ?? new \DateTimeImmutable('today', new \DateTimeZone('Europe/Warsaw')))->format('Y-m-d'),
            'content' => mb_substr($this->content, 0, 30),
            'comment' => $this->comment !== null ? mb_substr($this->comment, 0, 100) : null,
            'reference' => $this->reference !== null ? mb_substr($this->reference, 0, 200) : null,
            'servicePointAccountNumber' => $this->servicePointAccountNumber,
        ], static fn(mixed $value): bool => $value !== null);
    }
}
