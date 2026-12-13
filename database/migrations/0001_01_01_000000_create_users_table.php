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
        // Akun pengguna: identitas, email unik, hash kata sandi, token pengingat, dan waktu verifikasi.
        Schema::create('users', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // Nama tampilan entitas.
            $table->string('name');
            // Alamat email sebagai identitas akun atau pemulihan kata sandi.
            $table->string('email')->unique();
            // Waktu verifikasi email; null berarti belum diverifikasi.
            $table->timestamp('email_verified_at')->nullable();
            // Hash kata sandi akun, bukan kata sandi teks biasa.
            $table->string('password');
            // Token sesi remember me agar login dapat diingat tanpa menyimpan kata sandi.
            $table->rememberToken();
            // Waktu created_at dan updated_at untuk pelacakan pembuatan serta perubahan.
            $table->timestamps();
        });

        // Token pemulihan kata sandi per email beserta waktu pembuatannya.

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            // Alamat email sebagai identitas akun atau pemulihan kata sandi.
            $table->string('email')->primary();
            // Token untuk alur pemulihan kata sandi.
            $table->string('token');
            // Waktu pembuatan atau pengantrean dalam format kolom yang ditentukan.
            $table->timestamp('created_at')->nullable();
        });

        // Sesi browser: ID, pemilik opsional, IP, user agent, payload, dan aktivitas terakhir.

        Schema::create('sessions', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->string('id')->primary();
            // Akun pemilik atau pelaku yang terkait dengan baris ini.
            $table->foreignId('user_id')->nullable()->index();
            // Alamat IP klien sesi; panjang 45 menampung IPv4 maupun IPv6.
            $table->string('ip_address', 45)->nullable();
            // Identitas browser/perangkat klien bila tersedia.
            $table->text('user_agent')->nullable();
            // Data serialisasi untuk sesi, job, atau riwayat sesuai tabel induk.
            $table->longText('payload');
            // Waktu aktivitas sesi terakhir; indeks membantu pembersihan sesi kedaluwarsa.
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Hapus tabel yang dibuat migrasi ini ketika rollback dijalankan.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
