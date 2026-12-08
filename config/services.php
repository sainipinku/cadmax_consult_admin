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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'aadhar' => [
        'key' => env('SENDBOX_API_KEY'),
        'secret' => env('SENDBOX_API_SECRET'),
        'version' => env('SENDBOX_API_VERSION'),
        'base_path' => env('SENDBOX_BASE_PATH'),
    ],

    'bunny_cdn' => [
        'access_key' => env('BUNNY_ACCESS_KEY'),
        'storage_zone_name' => env('BUNNY_STORAGE_ZONE_NAME'),
        'host_name' => env('REGION') ? env('REGION') . '.' . env('BASE_HOSTNAME') : env('BASE_HOSTNAME'),
        'base_host_name' => env('BASE_HOSTNAME'),
        'region' => env('REGION'),
    ],

    'google' => [
        'maps_api_key' => env('GOOGLE_MAPS_API_KEY', env('VITE_GOOGLE_MAPS_API_KEY')),
    ],

    'mapbox' => [
        'token' => env('MAPBOX_TOKEN', env('VITE_MAPBOX_TOKEN')),
    ],

    'openrouteservice' => [
        'api_key' => env('OPENROUTESERVICE_API_KEY', env('VITE_OPENROUTESERVICE_API_KEY')),
    ],

    'carto' => [
        'api_key' => env('CARTO_API_KEY', env('VITE_CARTO_API_KEY')),
    ],

    'whatsapp' => [
        'version' => env('WHATSAPP_API_VERSION', env('WHATSAPP_GRAPH_VERSION', 'v25.0')),
        'waba_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID', env('WHATSAPP_WABA_ID')),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'token' => env('WHATSAPP_TOKEN', env('WHATSAPP_ACCESS_TOKEN')),
        'app_id' => env('WHATSAPP_APP_ID'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'webhook_verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN'),
        'otp_template' => env('WHATSAPP_OTP_TEMPLATE', 'track_my_survey_otp'),
        'otp_lang' => env('WHATSAPP_OTP_LANG', 'en'),
        'otp_include_button' => filter_var(env('WHATSAPP_OTP_INCLUDE_BUTTON', true), FILTER_VALIDATE_BOOL),
    ],

];
