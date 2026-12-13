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

    // Kredensial layanan email Postmark.
    'postmark' => [
        // Kunci akses layanan pada blok ini, dibaca dari lingkungan.
        'key' => env('POSTMARK_API_KEY'),
    ],

    // Kredensial layanan email Resend.
    'resend' => [
        // Kunci akses layanan pada blok ini, dibaca dari lingkungan.
        'key' => env('RESEND_API_KEY'),
    ],

    // Kredensial layanan email Amazon SES.
    'ses' => [
        // Kunci akses layanan pada blok ini, dibaca dari lingkungan.
        'key' => env('AWS_ACCESS_KEY_ID'),
        // Kunci rahasia AWS yang tidak disimpan langsung di source code.
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        // Wilayah layanan AWS.
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Konfigurasi integrasi notifikasi Slack opsional.
    'slack' => [
        // Tujuan dan autentikasi pesan notifikasi Slack.
        'notifications' => [
            // Token bot untuk autentikasi notifikasi Slack.
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            // Saluran Slack tujuan notifikasi.
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
