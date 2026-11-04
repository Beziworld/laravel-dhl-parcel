<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Data;

/**
 * Decoded label (and customs documents for international shipments).
 */
final readonly class Label
{
    public function __construct(
        public string $shipmentId,
        public string $type,
        public string $content,
        public ?string $mimeType,
        public ?string $fileName,
        public ?string $cn23 = null,
        public ?string $proforma = null,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $decode = static fn(string $key): ?string => is_string($data[$key] ?? null) && $data[$key] !== '' && ($decoded = base64_decode($data[$key], true)) !== false ? $decoded : null;
        $string = static fn(string $key): ?string => is_scalar($data[$key] ?? null) && (string) $data[$key] !== '' ? (string) $data[$key] : null;

        return new self(
            shipmentId: $string('shipmentId') ?? '',
            type: $string('labelType') ?? '',
            content: $decode('labelData') ?? '',
            mimeType: $string('labelMimeType'),
            fileName: $string('labelName'),
            cn23: $decode('cn23Data'),
            proforma: $decode('fvProformaData'),
        );
    }
}
