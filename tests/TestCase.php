<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Tests;

use Beziworld\DhlParcel\DhlParcelServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    public const string ENDPOINT = 'https://sandbox.dhl24.com.pl/webapi2/provider/service.html?ws=1';

    protected function getPackageProviders($app): array
    {
        return [DhlParcelServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('dhl-parcel.username', 'API_USER');
        $app['config']->set('dhl-parcel.password', 'API_PASS');
        $app['config']->set('dhl-parcel.account_number', '6000000');
        $app['config']->set('dhl-parcel.sandbox', true);
        $app['config']->set('dhl-parcel.shipper', [
            'name' => 'ACME Sp. z o.o.',
            'postal_code' => '00-001',
            'city' => 'Warszawa',
            'street' => 'Prosta',
            'house_number' => '1',
            'contact_person' => 'Jan Nadawca',
            'contact_phone' => '+48 500 600 700',
            'contact_email' => 'shop@acme.pl',
        ]);
    }

    /**
     * Wraps a response body in a SOAP envelope.
     */
    public static function soap(string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns1="' . self::ENDPOINT . '"><SOAP-ENV:Body>' . $body . '</SOAP-ENV:Body></SOAP-ENV:Envelope>';
    }
}
