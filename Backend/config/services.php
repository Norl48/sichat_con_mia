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

    // Credenciales de WhatsApp Cloud API. Centralizadas aqui para que el
    // codigo del motor FlowMaker no use env() directo (rompe bajo
    // config:cache). El resto del codigo legacy aun usa env() y queda como
    // deuda pendiente de migrar.
    'whatsapp' => [
        'phone_id' => env('WHATSAPP_PHONE_ID'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
    ],

];
