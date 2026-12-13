<?php

use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

// Daftarkan binding dan boot aplikasi terlebih dahulu, lalu integrasi autentikasi Fortify.
return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
];
