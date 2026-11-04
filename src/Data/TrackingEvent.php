<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Data;

use Carbon\CarbonImmutable;

/**
 * Track and trace event: DHL status code, description and terminal.
 */
final readonly class TrackingEvent
{
    public function __construct(
        public string $status,
        public ?string $description,
        public ?string $terminal,
        public ?CarbonImmutable $occurredAt,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $string = static fn(string $key): ?string => is_scalar($data[$key] ?? null) && (string) $data[$key] !== '' ? (string) $data[$key] : null;
        $timestamp = $string('timestamp');

        return new self(
            status: $string('status') ?? '',
            description: $string('description'),
            terminal: $string('terminal'),
            occurredAt: $timestamp !== null ? CarbonImmutable::parse($timestamp, 'Europe/Warsaw') : null,
        );
    }
}
