<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Console;

use Beziworld\DhlParcel\Polling\TrackingPoller;
use Illuminate\Console\Command;
use Throwable;

/**
 * Polls the tracking of shipments and dispatches ShipmentStatusChanged for changed statuses; meant for the scheduler.
 */
final class TrackCommand extends Command
{
    /** @var string */
    protected $signature = 'dhl-parcel:track
        {numbers?* : Shipment numbers to track (the configured resolver is used when omitted)}';

    /** @var string */
    protected $description = 'Check DHL24 tracking and dispatch an event for every changed shipment status';

    public function handle(TrackingPoller $poller): int
    {
        $numbers = $this->argument('numbers');
        $numbers = is_array($numbers) ? array_values(array_filter($numbers, is_string(...))) : [];

        if ($numbers === []) {
            try {
                $resolved = $poller->resolveNumbers();
            } catch (Throwable $exception) {
                $this->components->error($exception->getMessage());

                return self::FAILURE;
            }

            if ($resolved === null) {
                $this->components->error('Pass shipment numbers or configure dhl-parcel.tracking.resolver.');

                return self::FAILURE;
            }

            $numbers = $resolved;
        }

        $status = self::SUCCESS;
        $changed = 0;

        foreach ($numbers as $number) {
            try {
                $event = $poller->poll($number);
            } catch (Throwable $exception) {
                $this->components->error(sprintf('%s: %s', $number, $exception->getMessage()));
                $status = self::FAILURE;

                continue;
            }

            if ($event !== null) {
                $changed++;
                $this->line(sprintf('%s: %s → %s', $number, $event->previousStatus ?? 'new', $event->status()), verbosity: 'v');
            }
        }

        $this->components->info(sprintf('Checked %d shipment(s), %d status change(s).', count($numbers), $changed));

        return $status;
    }
}
