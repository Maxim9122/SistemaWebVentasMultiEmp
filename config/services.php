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

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'facturacion' => [
        'url' => env('FACTURACION_API_URL'),
        'platform_key' => env('FACTURACION_PLATFORM_KEY'),
        'onboarding_webhook_secret' => env('FACTURACION_ONBOARDING_WEBHOOK_SECRET'),
    ],

    'mercadopago' => [
        'client_id' => env('MERCADOPAGO_CLIENT_ID'),
        'client_secret' => env('MERCADOPAGO_CLIENT_SECRET'),
        'redirect_uri' => env('MERCADOPAGO_REDIRECT_URI'),
        'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
    ],

    'recaptcha' => [
        'site_key' => env('RECAPTCHA_SITE_KEY'),
        'secret_key' => env('RECAPTCHA_SECRET_KEY'),
    ],

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'vision_model' => env('ANTHROPIC_VISION_MODEL', 'claude-sonnet-5-5'),
        // Solo interpretación lingüística de una frase corta (venta por
        // voz) — sin catálogo ni razonamiento complejo, alcanza un modelo
        // chico y más barato que el de visión.
        'text_model' => env('ANTHROPIC_TEXT_MODEL', 'claude-haiku-5-5'),
    ],

    'openfoodfacts' => [
        'url' => env('OPENFOODFACTS_API_URL', 'https://world.openfoodfacts.org'),
    ],

    'openbeautyfacts' => [
        'url' => env('OPENBEAUTYFACTS_API_URL', 'https://world.openbeautyfacts.org'),
    ],

    'openproductsfacts' => [
        'url' => env('OPENPRODUCTSFACTS_API_URL', 'https://world.openproductsfacts.org'),
    ],

];
