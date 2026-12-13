<?php

namespace App\Livewire\Actions;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Features\SupportRedirects\Redirector;

/** Aksi logout bersama untuk mengakhiri sesi web secara aman. */
class Logout
{
    /**
     * Log the current user out of the application.
     */
    // Logout guard web, batalkan sesi, ganti token CSRF, lalu arahkan ke halaman utama.
    public function __invoke(): Redirector|RedirectResponse
    {
        Auth::guard('web')->logout();

        // Batalkan sesi lama dan ganti token CSRF agar sesi yang sudah keluar tidak dipakai ulang.
        Session::invalidate();
        Session::regenerateToken();

        return redirect('/');
    }
}
