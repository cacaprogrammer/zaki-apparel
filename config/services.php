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

    'admin' => [
        // Kode rahasia untuk mendaftar akun admin lewat halaman /admin/register.
        'registration_code' => env('ADMIN_REGISTRATION_CODE'),
    ],

    'google' => [
        // Login dengan Google (Laravel Socialite).
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', 'http://localhost:8000/auth/google/callback'),
    ],

    'rajaongkir' => [
        // Shipping Delivery (Komship) - mode uji coba (sandbox), tidak membuat pengiriman asli.
        'base_url' => env('RAJAONGKIR_BASE_URL', 'https://api-sandbox.collaborator.komerce.id'),
        'api_key' => env('RAJAONGKIR_API_KEY'),

        // ID alamat asal toko (Jodipan, Blimbing, Malang, 65137).
        'origin_id' => env('RAJAONGKIR_ORIGIN_ID', 46724),

        // Data pengirim (toko) yang dikirim saat membuat order pengiriman.
        'shipper' => [
            'brand' => env('SHIPPER_BRAND', 'ZAKI APPAREL'),
            'name' => env('SHIPPER_NAME', 'ZAKI APPAREL'),
            'phone' => env('SHIPPER_PHONE'),
            'email' => env('SHIPPER_EMAIL'),
            'address' => env('SHIPPER_ADDRESS', 'Jl. Gatot Subroto Gang 1, Jodipan, Blimbing, Kota Malang, Jawa Timur'),
        ],
    ],

];