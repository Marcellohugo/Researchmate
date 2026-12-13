<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

/** Menerapkan perilaku dasar aplikasi untuk waktu immutable, keamanan database, dan kekuatan kata sandi. */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    // Titik pendaftaran binding layanan; aplikasi ini belum memerlukan binding tambahan.
    public function register(): void
    {
        // Tidak ada layanan tambahan yang perlu didaftarkan pada tahap register.
    }

    /**
     * Bootstrap any application services.
     */
    // Terapkan konfigurasi bawaan setelah seluruh provider terdaftar.
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    // Gunakan tanggal immutable, larang perintah destruktif di produksi, dan tetapkan aturan kata sandi produksi.
    protected function configureDefaults(): void
    {
        // Tanggal immutable mencegah perubahan tak sengaja pada objek waktu yang dipakai ulang.
        Date::use(CarbonImmutable::class);

        // Blokir perintah Artisan destruktif ketika aplikasi berjalan pada lingkungan production.
        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Di produksi wajib minimal 12 karakter, huruf besar/kecil, angka, dan simbol tanpa pemeriksaan jaringan.
        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
            : null,
        );
    }
}
