<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'momo' => [
        'endpoint' => env('MOMO_ENDPOINT', 'https://test-payment.momo.vn/v2/gateway/api/create'),
        'partner_code' => env('MOMO_PARTNER_CODE', 'MOMOBKUN20180529'),
        'access_key' => env('MOMO_ACCESS_KEY', 'klm05TvNBzhg7h7j'),
        'secret_key' => env('MOMO_SECRET_KEY', 'at67qH6mk8w5Y1nAyMoYKMWACiEi2bsa'),
        'request_type' => env('MOMO_REQUEST_TYPE', 'payWithMethod'),
        'verify_ssl' => env('MOMO_VERIFY_SSL', false),
        'redirect_url' => env('MOMO_REDIRECT_URL') ?: (rtrim((string) env('APP_URL', ''), '/') !== '' ? rtrim((string) env('APP_URL', ''), '/') . '/payment/momo/callback' : null),
        'ipn_url' => env('MOMO_IPN_URL') ?: (rtrim((string) env('APP_URL', ''), '/') !== '' ? rtrim((string) env('APP_URL', ''), '/') . '/api/v1/payment/momo/ipn' : null),
    ],

    'vietqr' => [
        'webhook_secret' => env('VIETQR_WEBHOOK_SECRET'),
    ],

    'ghn' => [
        'base_url' => env('GHN_BASE_URL', env('GHN_API_URL', 'https://online-gateway.ghn.vn/shiip/public-api/v2')),
        'api_url' => env('GHN_BASE_URL', env('GHN_API_URL', 'https://online-gateway.ghn.vn/shiip/public-api/v2')),
        'token' => env('GHN_TOKEN', env('GHN_API_TOKEN')),
        'api_token' => env('GHN_TOKEN', env('GHN_API_TOKEN')),
        'shop_id' => (int) env('GHN_SHOP_ID', 0),
        'from_district_id' => (int) env('GHN_FROM_DISTRICT_ID', env('GHN_SENDER_DISTRICT_ID', 0)),
        'from_ward_code' => (string) env('GHN_FROM_WARD_CODE', env('GHN_SENDER_WARD_CODE', '')),
        'return_phone' => (string) env('GHN_RETURN_PHONE', ''),
        'return_address' => (string) env('GHN_RETURN_ADDRESS', ''),
        'webhook_secret' => env('GHN_WEBHOOK_SECRET'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI') ?: (rtrim((string) env('APP_URL', ''), '/') !== '' ? rtrim((string) env('APP_URL', ''), '/') . '/api/v1/auth/google/callback' : null),
    ],

    'cloudinary' => [
        'cloud_name' => env('CLOUDINARY_CLOUD_NAME'),
        'api_key' => env('CLOUDINARY_API_KEY'),
        'api_secret' => env('CLOUDINARY_API_SECRET'),
        'folder' => env('CLOUDINARY_FOLDER', 'camerahub'),
    ],

    'brevo' => [
        'api_key' => env('BREVO_API_KEY'),
        'sender_email' => env('BREVO_SENDER_EMAIL', env('MAIL_FROM_ADDRESS', 'nvmtein@gmail.com')),
        'sender_name' => env('BREVO_SENDER_NAME', env('MAIL_FROM_NAME', 'CameraHub Store')),
        'is_render' => (bool) env('RENDER', false),
    ],

];

