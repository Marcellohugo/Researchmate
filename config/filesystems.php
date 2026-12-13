<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    // Disk bawaan; local menyimpan PDF dan laporan di area privat aplikasi.
    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    // Daftar disk penyimpanan yang dapat dipilih melalui Storage.
    'disks' => [

        // Disk berkas privat yang tidak berada di direktori public.
        'local' => [
            // Implementasi penyimpanan untuk disk ini.
            'driver' => 'local',
            // Direktori dasar seluruh path relatif pada disk ini.
            'root' => storage_path('app/private'),
            // Mengizinkan Laravel menyediakan mekanisme penyajian berkas pada disk lokal.
            'serve' => true,
            // Menentukan apakah kegagalan operasi berkas dilempar sebagai exception.
            'throw' => false,
            // Menentukan apakah kegagalan operasi berkas dilaporkan ke exception handler.
            'report' => false,
        ],

        // Disk untuk berkas yang memang boleh diakses secara publik.
        'public' => [
            // Implementasi penyimpanan untuk disk ini.
            'driver' => 'local',
            // Direktori dasar seluruh path relatif pada disk ini.
            'root' => storage_path('app/public'),
            // URL dasar saat disk membentuk tautan berkas.
            'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/storage',
            // Visibilitas bawaan berkas yang ditulis ke disk.
            'visibility' => 'public',
            // Menentukan apakah kegagalan operasi berkas dilempar sebagai exception.
            'throw' => false,
            // Menentukan apakah kegagalan operasi berkas dilaporkan ke exception handler.
            'report' => false,
        ],

        // Disk penyimpanan objek Amazon S3 atau layanan yang kompatibel.
        's3' => [
            // Implementasi penyimpanan untuk disk ini.
            'driver' => 's3',
            // Access key penyimpanan objek dari lingkungan.
            'key' => env('AWS_ACCESS_KEY_ID'),
            // Secret key penyimpanan objek dari lingkungan.
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            // Wilayah layanan penyimpanan objek.
            'region' => env('AWS_DEFAULT_REGION'),
            // Bucket tujuan penyimpanan berkas.
            'bucket' => env('AWS_BUCKET'),
            // URL dasar saat disk membentuk tautan berkas.
            'url' => env('AWS_URL'),
            // Alamat API khusus untuk penyimpanan objek kompatibel S3.
            'endpoint' => env('AWS_ENDPOINT'),
            // Memakai nama bucket pada path URL jika endpoint membutuhkannya.
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            // Menentukan apakah kegagalan operasi berkas dilempar sebagai exception.
            'throw' => false,
            // Menentukan apakah kegagalan operasi berkas dilaporkan ke exception handler.
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    // Pemetaan symlink yang dibuat oleh artisan storage:link.
    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
