<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Console;

use Beziworld\DhlParcel\DhlParcelClient;
use Beziworld\DhlParcel\Exceptions\DhlParcelException;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Verifies the WebAPI2 credentials with a read-only lookup of the services available for the sender postal code.
 */
final class PingCommand extends Command
{
    /** @var string */
    protected $signature = 'dhl-parcel:ping';

    /** @var string */
    protected $description = 'Check the DHL24 WebAPI2 credentials and connection with a read-only request';

    public function handle(): int
    {
        try {
            $client = $this->laravel->make(DhlParcelClient::class);
            $postalCode = $client->defaultShipper()->postalCode ?? '00-001';
            $services = $client->postalCodeServices($postalCode, CarbonImmutable::now('Europe/Warsaw')->addWeekday());
        } catch (DhlParcelException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Connected to DHL24 (%s): %d service flags returned for postal code %s.',
            $client->config()->sandbox ? 'sandbox' : 'production',
            count($services),
            $postalCode,
        ));

        return self::SUCCESS;
    }
}
