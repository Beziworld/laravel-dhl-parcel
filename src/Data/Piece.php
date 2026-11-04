<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Data;

/**
 * Package, envelope or pallet: dimensions in whole centimetres, weight in kilograms.
 */
final readonly class Piece
{
    public const string PACKAGE = 'PACKAGE';

    public const string ENVELOPE = 'ENVELOPE';

    public const string PALLET = 'PALLET';

    public function __construct(
        public float $weight,
        public int $length = 0,
        public int $width = 0,
        public int $height = 0,
        public string $type = self::PACKAGE,
        public int $quantity = 1,
        public bool $nonStandard = false,
    ) {}

    /**
     * @return array<string, int|float|string|bool>
     */
    public function toArray(): array
    {
        $piece = ['type' => $this->type, 'weight' => $this->weight, 'quantity' => $this->quantity, 'nonStandard' => $this->nonStandard];

        if ($this->type !== self::ENVELOPE) {
            $piece += ['width' => $this->width, 'height' => $this->height, 'length' => $this->length];
        }

        return $piece;
    }
}
