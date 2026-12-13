<?php

use Illuminate\Support\Facades\Route;

// Profil hanya tersedia bagi pengguna yang sudah login; URL settings diarahkan ke profil.
Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::livewire('settings/profile', 'pages::settings.profile')->name('profile.edit');
});

Route::middleware(['auth'])->group(function () {
    // Komponen Livewire menyimpan pilihan tampilan antarmuka pengguna.
    Route::livewire('settings/appearance', 'pages::settings.appearance')->name('appearance.edit');

    // Pengaturan keamanan memerlukan konfirmasi kata sandi sebelum halaman ditampilkan.
    Route::livewire('settings/security', 'pages::settings.security')
        ->middleware([
            'password.confirm',
        ])
        ->name('security.edit');
});
