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

];
