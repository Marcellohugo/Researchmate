<?php

use Illuminate\Support\Str;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Cache Store
    |--------------------------------------------------------------------------
    |
    | This option controls the default cache store that will be used by the
    | framework. This connection is utilized if another isn't explicitly
    | specified when running a cache operation inside the application.
    |
    */

    // Cache store bawaan untuk cache hasil, kunci proses, dan checkpoint embedding.
    'default' => env('CACHE_STORE', 'database'),

    /*
    |--------------------------------------------------------------------------
    | Cache Stores
    |--------------------------------------------------------------------------
    |
    | Here you may define all of the cache "stores" for your application as
    | well as their drivers. You may even define multiple stores for the
    | same cache driver to group types of items stored in your caches.
    |
    | Supported drivers: "array", "database", "file", "memcached",
    |                    "redis", "dynamodb", "storage", "octane",
    |                    "session", "failover", "null"
    |
    */

    // Pilihan penyimpanan cache beserta parameter koneksinya.
    'stores' => [

        // Cache di memori proses yang cocok untuk isolasi pengujian.
        'array' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'array',
            // Menentukan apakah nilai cache memori diserialisasi.
            'serialize' => false,
        ],

        // Cache persisten melalui tabel database.
        'database' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'database',
            // Koneksi database atau Redis yang digunakan store ini.
            'connection' => env('DB_CACHE_CONNECTION'),
            // Tabel penyimpanan entri cache.
            'table' => env('DB_CACHE_TABLE', 'cache'),
            // Koneksi untuk kunci atomik agar pekerjaan bersamaan tidak bertabrakan.
            'lock_connection' => env('DB_CACHE_LOCK_CONNECTION'),
            // Tabel penyimpanan kunci cache berbasis database.
            'lock_table' => env('DB_CACHE_LOCK_TABLE'),
        ],

        // Cache persisten pada berkas lokal.
        'file' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'file',
            // Lokasi data cache pada media penyimpanan yang dipilih.
            'path' => storage_path('framework/cache/data'),
            // Direktori kunci atomik untuk store berkas.
            'lock_path' => storage_path('framework/cache/data'),
        ],

        // Cache melalui disk Laravel Storage.
        'storage' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'storage',
            // Disk Storage tempat cache ditulis.
            'disk' => env('CACHE_STORAGE_DISK'),
            // Lokasi data cache pada media penyimpanan yang dipilih.
            'path' => env('CACHE_STORAGE_PATH', 'framework/cache/data'),
        ],

        // Cache melalui server Memcached.
        'memcached' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'memcached',
            // Identitas koneksi Memcached yang dapat dipakai ulang.
            'persistent_id' => env('MEMCACHED_PERSISTENT_ID'),
            // Kredensial autentikasi Memcached, jika server mengharuskannya.
            'sasl' => [
                env('MEMCACHED_USERNAME'),
                env('MEMCACHED_PASSWORD'),
            ],
            // Opsi tambahan klien Memcached.
            'options' => [
                // Memcached::OPT_CONNECT_TIMEOUT => 2000,
            ],
            // Daftar server Memcached yang menerima data cache.
            'servers' => [
                [
                    // Alamat server layanan pada blok konfigurasi ini.
                    'host' => env('MEMCACHED_HOST', '127.0.0.1'),
                    // Port layanan pada blok konfigurasi ini.
                    'port' => env('MEMCACHED_PORT', 11211),
                    // Bobot pembagian data pada server Memcached ini.
                    'weight' => 100,
                ],
            ],
        ],

        // Cache melalui koneksi Redis yang dikonfigurasi di database.php.
        'redis' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'redis',
            // Koneksi database atau Redis yang digunakan store ini.
            'connection' => env('REDIS_CACHE_CONNECTION', 'cache'),
            // Koneksi untuk kunci atomik agar pekerjaan bersamaan tidak bertabrakan.
            'lock_connection' => env('REDIS_CACHE_LOCK_CONNECTION', 'default'),
        ],

        // Cache melalui tabel Amazon DynamoDB.
        'dynamodb' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'dynamodb',
            // Kunci akses layanan yang dibaca dari lingkungan.
            'key' => env('AWS_ACCESS_KEY_ID'),
            // Kunci rahasia layanan yang dibaca dari lingkungan.
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            // Wilayah layanan cloud.
            'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
            // Tabel penyimpanan entri cache.
            'table' => env('DYNAMODB_CACHE_TABLE', 'cache'),
            // Alamat API layanan khusus bila digunakan.
            'endpoint' => env('DYNAMODB_ENDPOINT'),
        ],

        // Store cache yang disediakan lingkungan Laravel Octane.
        'octane' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'octane',
        ],

        // Mencoba store sesuai urutan daftar ketika store sebelumnya gagal.
        'failover' => [
            // Implementasi backend yang digunakan oleh konfigurasi pada blok ini.
            'driver' => 'failover',
            // Pilihan penyimpanan cache beserta parameter koneksinya.
            'stores' => [
                'database',
                'array',
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Cache Key Prefix
    |--------------------------------------------------------------------------
    |
    | When utilizing the APC, database, memcached, Redis, and DynamoDB cache
    | stores, there might be other applications using the same cache. For
    | that reason, you may prefix every cache key to avoid collisions.
    |
    */

    // Awalan kunci untuk memisahkan cache aplikasi dari aplikasi lain.
    'prefix' => env('CACHE_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-cache-'),

    /*
    |--------------------------------------------------------------------------
    | Serializable Classes
    |--------------------------------------------------------------------------
    |
    | This value determines the classes that can be unserialized from cache
    | storage. By default, no PHP classes will be unserialized from your
    | cache to prevent gadget chain attacks if your APP_KEY is leaked.
    |
    */

    // Menolak pemulihan objek PHP dari cache untuk membatasi risiko deserialisasi.
    'serializable_classes' => false,

];
