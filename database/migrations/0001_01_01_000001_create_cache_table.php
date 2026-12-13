<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Migrasi membuat tabel dan constraint; metode down menghapus struktur yang dibuat metode up.
return new class extends Migration
{
    /**
     * Buat struktur penyimpanan beserta indeks dan relasi yang dibutuhkan.
     */
    public function up(): void
    {
        // Entri cache persisten: kunci unik, nilai, dan waktu kedaluwarsa.
        Schema::create('cache', function (Blueprint $table) {
            // Kunci unik untuk pencarian entri cache atau kunci proses.
            $table->string('key')->primary();
            // Nilai cache yang diserialisasi.
            $table->mediumText('value');
            // Waktu kedaluwarsa cache atau kunci dalam Unix timestamp.
            $table->bigInteger('expiration')->index();
        });

        // Kunci atomik cache: nama kunci, pemilik, dan masa berlaku reservasi.

        Schema::create('cache_locks', function (Blueprint $table) {
            // Kunci unik untuk pencarian entri cache atau kunci proses.
            $table->string('key')->primary();
            // Identitas pemegang kunci agar pelepasan lock tidak mengambil milik proses lain.
            $table->string('owner');
            // Waktu kedaluwarsa cache atau kunci dalam Unix timestamp.
            $table->bigInteger('expiration')->index();
        });
    }

    /**
     * Hapus tabel yang dibuat migrasi ini ketika rollback dijalankan.
     */
    public function down(): void
    {
        Schema::dropIfExists('cache');
        Schema::dropIfExists('cache_locks');
    }
};
