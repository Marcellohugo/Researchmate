<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Memastikan email dan token autentikasi bertipe string sebelum normalisasi awal Fortify. */
class ValidateAuthenticationInput
{
    // Pada POST, tolak tipe input yang tidak aman lalu teruskan permintaan ke middleware berikutnya.
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST')) {
            // Fortify menormalisasi email dan memeriksa token reset sebelum validasi lengkapnya.
            $request->validate([
                'email' => ['sometimes', 'nullable', 'string'],
                'token' => ['sometimes', 'nullable', 'string'],
            ]);
        }

        return $next($request);
    }
}
