<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'logestechs' => [
        'email' => env('LOGESTECHS_EMAIL'),
        'password' => env('LOGESTECHS_PASSWORD'),
        'company_id' => env('LOGESTECHS_COMPANY_ID', 186),
        'sender_phone' => env('LOGESTECHS_SENDER_PHONE', '0780978370'),
        'sender_phone_secondary' => env('LOGESTECHS_SENDER_PHONE_SECONDARY', '0780148670'),
        'origin_address' => [
            'addressLine1' => env('LOGESTECHS_ORIGIN_ADDRESS', 'الزرقاء'),
            'regionId' => (int) env('LOGESTECHS_ORIGIN_REGION_ID', 44),
            'cityId' => (int) env('LOGESTECHS_ORIGIN_CITY_ID', 11804),
            'villageId' => (int) env('LOGESTECHS_ORIGIN_VILLAGE_ID', 40208),
        ],
    ],

];
