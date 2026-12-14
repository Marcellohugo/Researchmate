<?php

use Illuminate\Support\Str;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for database operations. This is
    | the connection which will be utilized unless another connection
    | is explicitly specified when you execute a query / statement.
    |
    */

    // Koneksi utama untuk query Eloquent, migrasi, dan transaksi aplikasi.
    'default' => env('DB_CONNECTION', 'pgsql'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Below are all of the database connections defined for your application.
    | An example configuration is provided for each database system which
    | is supported by Laravel. You're free to add / remove connections.
    |
    */

    // Kumpulan koneksi SQL yang tersedia.
    'connections' => [

        // Profil desktop memakai berkas lokal per pengguna. Docker tetap menggunakan PostgreSQL.
        'sqlite' => [
            'driver' => 'sqlite',
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => 'WAL',
            'transaction_mode' => 'IMMEDIATE',
        ],

        // Koneksi PostgreSQL yang menjadi database aplikasi.
        'pgsql' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'pgsql',
            // URL koneksi opsional; bila terisi dapat menggantikan parameter koneksi terpisah.
            'url' => env('DB_URL'),
            // Alamat server database atau Redis pada koneksi ini.
            'host' => env('DB_HOST', '127.0.0.1'),
            // Port layanan database atau Redis.
            'port' => env('DB_PORT', '5432'),
            // Nama database SQL atau nomor database Redis sesuai koneksi.
            'database' => env('DB_DATABASE', 'researchmate'),
            // Nama pengguna untuk autentikasi koneksi.
            'username' => env('DB_USERNAME', 'researchmate'),
            // Kata sandi koneksi yang dibaca dari lingkungan.
            'password' => env('DB_PASSWORD', ''),
            // Pengodean karakter yang digunakan koneksi PostgreSQL.
            'charset' => env('DB_CHARSET', 'utf8'),
            // Awalan tabel SQL atau kunci Redis sesuai blok ini.
            'prefix' => '',
            // Menerapkan awalan tabel pada nama indeks yang dibuat schema builder.
            'prefix_indexes' => true,
            // Schema PostgreSQL yang digunakan saat nama tabel tidak menyebut schema.
            'search_path' => 'public',
            // Kebijakan TLS untuk koneksi PostgreSQL.
            'sslmode' => env('DB_SSLMODE', 'prefer'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    // Pengaturan tabel pencatat migrasi yang telah dijalankan.
    'migrations' => [
        // Nama tabel riwayat migrasi.
        'table' => 'migrations',
        // Memperbarui tanggal migrasi saat migrasi paket dipublikasikan.
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    // Koneksi Redis opsional untuk cache, sesi, atau antrean.
    'redis' => [

        // Implementasi klien Redis yang dipakai PHP.
        'client' => env('REDIS_CLIENT', 'phpredis'),

        // Opsi bersama untuk klien Redis.
        'options' => [
            // Mode pengelompokan koneksi Redis.
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            // Awalan tabel SQL atau kunci Redis sesuai blok ini.
            'prefix' => env('REDIS_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-database-'),
            // Menentukan apakah koneksi Redis dipertahankan antar permintaan.
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        // Koneksi utama untuk query Eloquent, migrasi, dan transaksi aplikasi.
        'default' => [
            // URL koneksi opsional; bila terisi dapat menggantikan parameter koneksi terpisah.
            'url' => env('REDIS_URL'),
            // Alamat server database atau Redis pada koneksi ini.
            'host' => env('REDIS_HOST', '127.0.0.1'),
            // Nama pengguna untuk autentikasi koneksi.
            'username' => env('REDIS_USERNAME'),
            // Kata sandi koneksi yang dibaca dari lingkungan.
            'password' => env('REDIS_PASSWORD'),
            // Port layanan database atau Redis.
            'port' => env('REDIS_PORT', '6379'),
            // Nama database SQL atau nomor database Redis sesuai koneksi.
            'database' => env('REDIS_DB', '0'),
            // Jumlah percobaan ulang ketika koneksi Redis bermasalah.
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            // Strategi jeda sebelum percobaan koneksi Redis berikutnya.
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            // Jeda dasar strategi percobaan ulang Redis dalam milidetik.
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            // Batas atas jeda percobaan ulang Redis dalam milidetik.
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        // Koneksi Redis khusus cache agar terpisah dari data Redis utama.
        'cache' => [
            // URL koneksi opsional; bila terisi dapat menggantikan parameter koneksi terpisah.
            'url' => env('REDIS_URL'),
            // Alamat server database atau Redis pada koneksi ini.
            'host' => env('REDIS_HOST', '127.0.0.1'),
            // Nama pengguna untuk autentikasi koneksi.
            'username' => env('REDIS_USERNAME'),
            // Kata sandi koneksi yang dibaca dari lingkungan.
            'password' => env('REDIS_PASSWORD'),
            // Port layanan database atau Redis.
            'port' => env('REDIS_PORT', '6379'),
            // Nama database SQL atau nomor database Redis sesuai koneksi.
            'database' => env('REDIS_CACHE_DB', '1'),
            // Jumlah percobaan ulang ketika koneksi Redis bermasalah.
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            // Strategi jeda sebelum percobaan koneksi Redis berikutnya.
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            // Jeda dasar strategi percobaan ulang Redis dalam milidetik.
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            // Batas atas jeda percobaan ulang Redis dalam milidetik.
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

    ],

];
