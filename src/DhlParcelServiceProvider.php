<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel;

use Beziworld\DhlParcel\Console\PingCommand;
use Beziworld\DhlParcel\Console\TrackCommand;
use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Registers the DHL Parcel client, the console commands and the "about" section.
 */
final class DhlParcelServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/dhl-parcel.php', 'dhl-parcel');

        $this->app->singleton(DhlParcelConfig::class, static function (Application $app): DhlParcelConfig {
            /** @var array<string, mixed> $config */
            $config = $app->make(Config::class)->get('dhl-parcel', []);

            return DhlParcelConfig::fromArray($config);
        });

        $this->app->singleton(DhlParcelClient::class, static function (Application $app): DhlParcelClient {
            $config = $app->make(DhlParcelConfig::class);

            $logger = $config->logChannel === null ? null : $app->make('log')->channel($config->logChannel);

            return new DhlParcelClient(
                $app->make(HttpFactory::class),
                $config,
                $logger instanceof LoggerInterface ? $logger : null,
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/dhl-parcel.php' => $this->app->configPath('dhl-parcel.php')], 'dhl-parcel-config');
            $this->commands([PingCommand::class, TrackCommand::class]);
            $this->registerAboutSection();
        }
    }

    /**
     * Adds a "DHL Parcel" section to "php artisan about" without revealing any credential.
     */
    private function registerAboutSection(): void
    {
        if (! class_exists(AboutCommand::class)) {
            return;
        }

        AboutCommand::add('DHL Parcel', function (): array {
            $config = $this->app->make(Config::class);
            $configured = static fn(string $key): bool => is_scalar($value = $config->get($key)) && trim((string) $value) !== '';

            return [
                'Version' => InstalledVersions::isInstalled('beziworld/laravel-dhl-parcel')
                    ? (string) InstalledVersions::getPrettyVersion('beziworld/laravel-dhl-parcel')
                    : 'unknown',
                'Environment' => filter_var($config->get('dhl-parcel.sandbox', false), FILTER_VALIDATE_BOOL) ? 'sandbox' : 'production',
                'Credentials' => $configured('dhl-parcel.username') && $configured('dhl-parcel.password')
                    ? '<fg=green;options=bold>CONFIGURED</>'
                    : '<fg=yellow;options=bold>MISSING</>',
                'Tracking resolver' => is_string($resolver = $config->get('dhl-parcel.tracking.resolver')) && $resolver !== '' ? $resolver : 'none',
                'Log channel' => is_string($channel = $config->get('dhl-parcel.log.channel')) && $channel !== '' ? $channel : 'none',
            ];
        });
    }
}
