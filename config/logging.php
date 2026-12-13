<?php

use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\SyslogUdpHandler;
use Monolog\Processor\PsrLogMessageProcessor;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Log Channel
    |--------------------------------------------------------------------------
    |
    | This option defines the default log channel that is utilized to write
    | messages to your logs. The value provided here should match one of
    | the channels present in the list of "channels" configured below.
    |
    */

    // Saluran log bawaan aplikasi.
    'default' => env('LOG_CHANNEL', 'stack'),

    /*
    |--------------------------------------------------------------------------
    | Deprecations Log Channel
    |--------------------------------------------------------------------------
    |
    | This option controls the log channel that should be used to log warnings
    | regarding deprecated PHP and library features. This allows you to get
    | your application ready for upcoming major versions of dependencies.
    |
    */

    // Tujuan pencatatan penggunaan fitur PHP atau library yang akan dihapus.
    'deprecations' => [
        // Saluran log untuk peringatan deprecation.
        'channel' => env('LOG_DEPRECATIONS_CHANNEL', 'null'),
        // Menyertakan stack trace pada log deprecation bila diaktifkan.
        'trace' => env('LOG_DEPRECATIONS_TRACE', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Log Channels
    |--------------------------------------------------------------------------
    |
    | Here you may configure the log channels for your application. Laravel
    | utilizes the Monolog PHP logging library, which includes a variety
    | of powerful log handlers and formatters that you're free to use.
    |
    | Available drivers: "single", "daily", "monthly", "slack", "syslog",
    |                    "errorlog", "monolog", "custom", "stack"
    |
    */

    // Daftar saluran log beserta driver, tujuan, dan tingkat pencatatannya.
    'channels' => [

        // Mengirim log ke beberapa saluran sesuai LOG_STACK.
        'stack' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'stack',
            // Daftar saluran log beserta driver, tujuan, dan tingkat pencatatannya.
            'channels' => explode(',', (string) env('LOG_STACK', 'single')),
            // Menentukan apakah kegagalan menulis log pada salah satu saluran diabaikan.
            'ignore_exceptions' => false,
        ],

        // Menulis seluruh log pada satu berkas.
        'single' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'single',
            // Lokasi berkas log pada disk aplikasi.
            'path' => storage_path('logs/laravel.log'),
            // Tingkat terendah pesan yang dicatat oleh saluran ini.
            'level' => env('LOG_LEVEL', 'debug'),
            // Mengganti placeholder pesan dengan nilai konteks log.
            'replace_placeholders' => true,
        ],

        // Merotasi berkas log per hari.
        'daily' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'daily',
            // Lokasi berkas log pada disk aplikasi.
            'path' => storage_path('logs/laravel.log'),
            // Tingkat terendah pesan yang dicatat oleh saluran ini.
            'level' => env('LOG_LEVEL', 'debug'),
            // Jumlah arsip log yang dipertahankan sebelum rotasi menghapus arsip lama.
            'max_files' => env('LOG_DAILY_DAYS', 14),
            // Mengganti placeholder pesan dengan nilai konteks log.
            'replace_placeholders' => true,
        ],

        // Merotasi berkas log per bulan.
        'monthly' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'monthly',
            // Lokasi berkas log pada disk aplikasi.
            'path' => storage_path('logs/laravel.log'),
            // Tingkat terendah pesan yang dicatat oleh saluran ini.
            'level' => env('LOG_LEVEL', 'debug'),
            // Jumlah arsip log yang dipertahankan sebelum rotasi menghapus arsip lama.
            'max_files' => 3,
            // Mengganti placeholder pesan dengan nilai konteks log.
            'replace_placeholders' => true,
        ],

        // Mengirim pesan log ke webhook Slack bila saluran ini dipilih.
        'slack' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'slack',
            // Alamat layanan tujuan pada saluran ini.
            'url' => env('LOG_SLACK_WEBHOOK_URL'),
            // Nama pengirim log pada Slack.
            'username' => env('LOG_SLACK_USERNAME', env('APP_NAME', 'Laravel')),
            // Ikon pengirim log pada Slack.
            'emoji' => env('LOG_SLACK_EMOJI', ':boom:'),
            // Tingkat terendah pesan yang dicatat oleh saluran ini.
            'level' => env('LOG_LEVEL', 'critical'),
            // Mengganti placeholder pesan dengan nilai konteks log.
            'replace_placeholders' => true,
        ],

        // Mengirim log ke layanan syslog eksternal melalui handler Monolog.
        'papertrail' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'monolog',
            // Tingkat terendah pesan yang dicatat oleh saluran ini.
            'level' => env('LOG_LEVEL', 'debug'),
            // Kelas handler yang menulis atau membuang pesan log.
            'handler' => env('LOG_PAPERTRAIL_HANDLER', SyslogUdpHandler::class),
            // Argumen koneksi yang diteruskan ke handler Monolog.
            'handler_with' => [
                // Alamat server layanan pada blok konfigurasi ini.
                'host' => env('PAPERTRAIL_URL'),
                // Port layanan pada blok konfigurasi ini.
                'port' => env('PAPERTRAIL_PORT'),
                // Alamat koneksi TLS untuk pengiriman syslog eksternal.
                'connectionString' => 'tls://'.env('PAPERTRAIL_URL').':'.env('PAPERTRAIL_PORT'),
            ],
            // Pemroses konteks pesan sebelum log ditulis.
            'processors' => [PsrLogMessageProcessor::class],
        ],

        // Menulis log ke standard error agar dapat dikumpulkan runtime container.
        'stderr' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'monolog',
            // Tingkat terendah pesan yang dicatat oleh saluran ini.
            'level' => env('LOG_LEVEL', 'debug'),
            // Kelas handler yang menulis atau membuang pesan log.
            'handler' => StreamHandler::class,
            // Argumen koneksi yang diteruskan ke handler Monolog.
            'handler_with' => [
                // Stream keluaran yang menjadi tujuan handler.
                'stream' => 'php://stderr',
            ],
            // Formatter opsional untuk bentuk pesan log.
            'formatter' => env('LOG_STDERR_FORMATTER'),
            // Pemroses konteks pesan sebelum log ditulis.
            'processors' => [PsrLogMessageProcessor::class],
        ],

        // Menulis log melalui fasilitas syslog sistem operasi.
        'syslog' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'syslog',
            // Tingkat terendah pesan yang dicatat oleh saluran ini.
            'level' => env('LOG_LEVEL', 'debug'),
            // Kategori syslog yang dipakai aplikasi.
            'facility' => env('LOG_SYSLOG_FACILITY', LOG_USER),
            // Mengganti placeholder pesan dengan nilai konteks log.
            'replace_placeholders' => true,
        ],

        // Menulis pesan melalui fasilitas error_log PHP.
        'errorlog' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'errorlog',
            // Tingkat terendah pesan yang dicatat oleh saluran ini.
            'level' => env('LOG_LEVEL', 'debug'),
            // Mengganti placeholder pesan dengan nilai konteks log.
            'replace_placeholders' => true,
        ],

        // Membuang pesan log yang masuk ke saluran ini.
        'null' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'monolog',
            // Kelas handler yang menulis atau membuang pesan log.
            'handler' => NullHandler::class,
        ],

        // Berkas cadangan ketika konfigurasi logger gagal dibuat.
        'emergency' => [
            // Lokasi berkas log pada disk aplikasi.
            'path' => storage_path('logs/laravel.log'),
        ],

    ],

];
