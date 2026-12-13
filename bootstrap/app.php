<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

// Susun aplikasi Laravel dari direktori proyek dan daftarkan titik masuk HTTP serta terminal.
return Application::configure(basePath: dirname(__DIR__))
    // Web memakai routes/web.php, CLI memakai routes/console.php, dan health check tersedia pada /up.
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Belum ada middleware global tambahan; gunakan susunan bawaan Laravel.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Permintaan API atau klien yang menerima JSON mendapat error JSON, bukan halaman HTML.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
