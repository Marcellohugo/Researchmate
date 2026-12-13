<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

// Catat waktu awal permintaan untuk pengukuran durasi aplikasi.
define('LARAVEL_START', microtime(true));

// Jalankan respons pemeliharaan lebih dahulu bila penanda maintenance tersedia.
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Muat autoloader Composer untuk kelas aplikasi dan dependency.
require __DIR__.'/../vendor/autoload.php';

// Bangun Laravel, tangkap permintaan HTTP, lalu serahkan penanganannya ke aplikasi.
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
