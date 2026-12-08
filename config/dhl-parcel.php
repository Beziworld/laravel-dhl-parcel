<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | DHL24 WebAPI2 credentials
    |--------------------------------------------------------------------------
    |
    | WebAPI login and password issued by DHL Parcel Polska (request access
    | through the DHL24 contact form) and the 7-digit SAP number of the
    | account that pays for shipments. The sandbox (sandbox.dhl24.com.pl) has
    | separate credentials.
    |
    */

    'username' => env('DHL_PARCEL_USERNAME'),

    'password' => env('DHL_PARCEL_PASSWORD'),

    'account_number' => env('DHL_PARCEL_ACCOUNT_NUMBER'),

    'sandbox' => (bool) env('DHL_PARCEL_SANDBOX', false),

    'timeout' => (int) env('DHL_PARCEL_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | Defaults
    |--------------------------------------------------------------------------
    |
    | Sender used when a shipment does not define its own, and the default
    | label type: BLP (label printer PDF), LBLP (A4 PDF), ZBLP (ZPL 203 dpi),
    | ZBLP300 (ZPL 300 dpi) or LP (waybill).
    |
    */

    'label_type' => env('DHL_PARCEL_LABEL_TYPE', 'BLP'),

    'shipper' => [
        'name' => env('DHL_PARCEL_SHIPPER_NAME'),
        'postal_code' => env('DHL_PARCEL_SHIPPER_POSTAL_CODE'),
        'city' => env('DHL_PARCEL_SHIPPER_CITY'),
        'street' => env('DHL_PARCEL_SHIPPER_STREET'),
        'house_number' => env('DHL_PARCEL_SHIPPER_HOUSE_NUMBER'),
        'apartment_number' => env('DHL_PARCEL_SHIPPER_APARTMENT_NUMBER'),
        'contact_person' => env('DHL_PARCEL_SHIPPER_CONTACT_PERSON'),
        'contact_phone' => env('DHL_PARCEL_SHIPPER_PHONE'),
        'contact_email' => env('DHL_PARCEL_SHIPPER_EMAIL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Retries and logging
    |--------------------------------------------------------------------------
    |
    | Connection errors, HTTP 429 and 5xx responses of read-only operations
    | (labels, track and trace, postal code services, service points, prices)
    | are retried with an exponential delay (attempts is the total number of
    | tries, 1 disables retrying). SOAP faults are answers of the service and
    | are not repeated. createShipments, bookCourier, cancelCourierBooking and
    | deleteShipments are never retried, because DHL24 offers no idempotency
    | key for them.
    |
    | Set a log channel to record the method, URL, status and duration of
    | every request. Bodies, headers and credentials are never logged.
    |
    */

    'retry' => [
        'attempts' => (int) env('DHL_PARCEL_RETRY_ATTEMPTS', 3),
        'sleep' => (int) env('DHL_PARCEL_RETRY_SLEEP', 200),
    ],

    'log' => [
        'channel' => env('DHL_PARCEL_LOG_CHANNEL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Status tracking
    |--------------------------------------------------------------------------
    |
    | The "dhl-parcel:track" command dispatches ShipmentStatusChanged when the
    | latest track and trace event of a shipment changes. Without arguments it
    | tracks the shipment numbers returned by the resolver: an invokable
    | class, resolved from the container, returning an iterable of numbers
    | (e.g. of undelivered orders). The last seen status is kept in the cache
    | store for "ttl" seconds.
    |
    */

    'tracking' => [
        'resolver' => null,
        'cache_store' => env('DHL_PARCEL_TRACKING_CACHE_STORE'),
        'ttl' => (int) env('DHL_PARCEL_TRACKING_TTL', 60 * 60 * 24 * 30),
    ],

];
