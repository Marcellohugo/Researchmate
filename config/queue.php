<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Queue Connection Name
    |--------------------------------------------------------------------------
    |
    | Laravel's queue supports a variety of backends via a single, unified
    | API, giving you convenient access to each backend using identical
    | syntax for each. The default queue connection is defined below.
    |
    */

    // Backend antrean bawaan untuk job dokumen, chat, dan workflow.
    'default' => env('QUEUE_CONNECTION', 'database'),

    /*
    |--------------------------------------------------------------------------
    | Queue Connections
    |--------------------------------------------------------------------------
    |
    | Here you may configure the connection options for every queue backend
    | used by your application. An example configuration is provided for
    | each backend supported by Laravel. You're also free to add more.
    |
    | Drivers: "sync", "database", "beanstalkd", "sqs", "redis",
    |          "deferred", "background", "failover", "null"
    |
    */

    // Daftar backend antrean yang dapat dipilih saat dispatch.
    'connections' => [

        // Menjalankan job langsung pada proses pemanggil.
        'sync' => [
            // Implementasi backend antrean atau penyimpanan job gagal.
            'driver' => 'sync',
        ],

        // Backend antrean persisten atau koneksi database metadata sesuai blok.
        'database' => [
            // Implementasi backend antrean atau penyimpanan job gagal.
            'driver' => 'database',
            // Koneksi database atau Redis untuk backend antrean ini.
            'connection' => env('DB_QUEUE_CONNECTION'),
            // Tabel antrean atau metadata job pada blok ini.
            'table' => env('DB_QUEUE_TABLE', 'jobs'),
            // Nama antrean yang menerima job secara bawaan.
            'queue' => env('DB_QUEUE', 'default'),
            // Lama reservasi job dalam detik sebelum boleh diambil kembali; database memakai 1860 agar melebihi timeout worker.
            'retry_after' => (int) env('DB_QUEUE_RETRY_AFTER', 1860),
            // Menentukan apakah job menunggu transaksi database selesai sebelum dikirim.
            'after_commit' => true,
        ],

        // Backend antrean melalui server Beanstalkd.
        'beanstalkd' => [
            // Implementasi backend antrean atau penyimpanan job gagal.
            'driver' => 'beanstalkd',
            // Alamat server antrean Beanstalkd.
            'host' => env('BEANSTALKD_QUEUE_HOST', 'localhost'),
            // Nama antrean yang menerima job secara bawaan.
            'queue' => env('BEANSTALKD_QUEUE', 'default'),
            // Lama reservasi job dalam detik sebelum boleh diambil kembali; database memakai 1860 agar melebihi timeout worker.
            'retry_after' => (int) env('BEANSTALKD_QUEUE_RETRY_AFTER', 90),
            // Durasi tunggu pengambilan job; null atau nol mengikuti perilaku driver.
            'block_for' => 0,
            // Menentukan apakah job menunggu transaksi database selesai sebelum dikirim.
            'after_commit' => false,
        ],

        // Backend antrean Amazon SQS.
        'sqs' => [
            // Implementasi backend antrean atau penyimpanan job gagal.
            'driver' => 'sqs',
            // Access key layanan AWS untuk antrean.
            'key' => env('AWS_ACCESS_KEY_ID'),
            // Secret key layanan AWS untuk antrean.
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            // URL dasar antrean SQS.
            'prefix' => env('SQS_PREFIX', 'https://sqs.us-east-1.amazonaws.com/your-account-id'),
            // Nama antrean yang menerima job secara bawaan.
            'queue' => env('SQS_QUEUE', 'default'),
            // Akhiran nama antrean SQS bila digunakan.
            'suffix' => env('SQS_SUFFIX'),
            // Wilayah layanan antrean AWS.
            'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
            // Menentukan apakah job menunggu transaksi database selesai sebelum dikirim.
            'after_commit' => false,
        ],

        // Backend antrean Redis.
        'redis' => [
            // Implementasi backend antrean atau penyimpanan job gagal.
            'driver' => 'redis',
            // Koneksi database atau Redis untuk backend antrean ini.
            'connection' => env('REDIS_QUEUE_CONNECTION', 'default'),
            // Nama antrean yang menerima job secara bawaan.
            'queue' => env('REDIS_QUEUE', 'default'),
            // Lama reservasi job dalam detik sebelum boleh diambil kembali; database memakai 1860 agar melebihi timeout worker.
            'retry_after' => (int) env('REDIS_QUEUE_RETRY_AFTER', 90),
            // Durasi tunggu pengambilan job; null atau nol mengikuti perilaku driver.
            'block_for' => null,
            // Menentukan apakah job menunggu transaksi database selesai sebelum dikirim.
            'after_commit' => false,
        ],

        // Menjalankan job tertunda setelah respons HTTP dikirim pada proses yang sama.
        'deferred' => [
            // Implementasi backend antrean atau penyimpanan job gagal.
            'driver' => 'deferred',
        ],

        // Menjalankan job melalui proses latar belakang.
        'background' => [
            // Implementasi backend antrean atau penyimpanan job gagal.
            'driver' => 'background',
        ],

        // Mencoba koneksi antrean sesuai urutan jika backend utama gagal.
        'failover' => [
            // Implementasi backend antrean atau penyimpanan job gagal.
            'driver' => 'failover',
            // Daftar backend antrean yang dapat dipilih saat dispatch.
            'connections' => [
                'database',
                'deferred',
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Job Batching
    |--------------------------------------------------------------------------
    |
    | The following options configure the database and table that store job
    | batching information. These options can be updated to any database
    | connection and table which has been defined by your application.
    |
    */

    // Database dan tabel untuk melacak kumpulan job.
    'batching' => [
        // Backend antrean persisten atau koneksi database metadata sesuai blok.
        'database' => env('DB_CONNECTION', 'pgsql'),
        // Tabel antrean atau metadata job pada blok ini.
        'table' => 'job_batches',
    ],

    /*
    |--------------------------------------------------------------------------
    | Failed Queue Jobs
    |--------------------------------------------------------------------------
    |
    | These options configure the behavior of failed queue job logging so you
    | can control how and where failed jobs are stored. Laravel ships with
    | support for storing failed jobs in a simple file or in a database.
    |
    | Supported drivers: "database-uuids", "dynamodb", "file", "null"
    |
    */

    // Penyimpanan catatan job yang telah gagal setelah percobaan ulang.
    'failed' => [
        // Implementasi backend antrean atau penyimpanan job gagal.
        'driver' => env('QUEUE_FAILED_DRIVER', 'database-uuids'),
        // Backend antrean persisten atau koneksi database metadata sesuai blok.
        'database' => env('DB_CONNECTION', 'pgsql'),
        // Tabel antrean atau metadata job pada blok ini.
        'table' => 'failed_jobs',
    ],

];
