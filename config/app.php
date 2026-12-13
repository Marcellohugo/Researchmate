<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    // Nama aplikasi untuk judul dan notifikasi yang dibuat framework.
    'name' => env('APP_NAME', 'Laravel'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    // Lingkungan eksekusi yang dipakai untuk membedakan perilaku lokal, produksi, dan pengujian.
    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    // Mengendalikan penayangan rincian error; matikan di produksi agar informasi internal tidak terungkap.
    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    // URL dasar untuk pembentukan tautan, termasuk saat proses berjalan dari terminal.
    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    // Zona waktu bawaan untuk pengolahan tanggal dan waktu aplikasi.
    'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta'),

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    // Bahasa utama yang digunakan saat mengambil terjemahan.
    'locale' => env('APP_LOCALE', 'id'),

    // Bahasa cadangan jika kunci terjemahan tidak ditemukan pada bahasa utama.
    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'id'),

    // Lokalisasi data contoh yang dibuat Faker.
    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    // Algoritma enkripsi untuk nilai terenkripsi Laravel.
    'cipher' => 'AES-256-CBC',

    // Kunci enkripsi aplikasi yang wajib disimpan sebagai rahasia lingkungan.
    'key' => env('APP_KEY'),

    // Daftar kunci lama untuk membaca data terenkripsi saat rotasi kunci.
    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', '')),
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache", "array"
    |
    */

    // Penyimpanan penanda mode pemeliharaan aplikasi.
    'maintenance' => [
        // Cara menyimpan dan membaca status pemeliharaan.
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        // Cache store untuk penanda pemeliharaan jika driver cache dipakai.
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
