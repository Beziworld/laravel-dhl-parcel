<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the DHL Parcel client.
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

        $this->app->singleton(DhlParcelClient::class, static fn(Application $app): DhlParcelClient => new DhlParcelClient(
            $app->make(HttpFactory::class),
            $app->make(DhlParcelConfig::class),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/dhl-parcel.php' => $this->app->configPath('dhl-parcel.php')], 'dhl-parcel-config');
        }
    }
}
