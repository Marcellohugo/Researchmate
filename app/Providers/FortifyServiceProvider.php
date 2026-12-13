<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

/** Menghubungkan aksi, view autentikasi, dan pembatasan percobaan login Laravel Fortify. */
class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    // Titik pendaftaran binding tambahan; integrasi aktif didaftarkan pada boot.
    public function register(): void
    {
        // Tidak ada layanan tambahan yang perlu didaftarkan pada tahap register.
    }

    /**
     * Bootstrap any application services.
     */
    // Pasang aksi akun, tampilan autentikasi, dan limiter login.
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    // Pilih implementasi validasi registrasi dan pemulihan kata sandi milik aplikasi.
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    // Petakan halaman login, registrasi, konfirmasi, dan pemulihan kata sandi ke view proyek.
    private function configureViews(): void
    {
        Fortify::loginView(fn () => view('pages::auth.login'));
        Fortify::confirmPasswordView(fn () => view('pages::auth.confirm-password'));
        Fortify::registerView(fn () => view('pages::auth.register'));
        Fortify::resetPasswordView(fn () => view('pages::auth.reset-password'));
        Fortify::requestPasswordResetLinkView(fn () => view('pages::auth.forgot-password'));
    }

    /**
     * Configure rate limiting.
     */
    // Batasi login lima kali per menit untuk kombinasi email ternormalisasi dan IP klien.
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $email = $request->input(Fortify::username());
            // Normalisasi email dan gabungkan IP agar variasi huruf tidak melewati pembatasan login.
            $throttleKey = Str::transliterate(Str::lower(is_string($email) ? $email : '').'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

    }
}
