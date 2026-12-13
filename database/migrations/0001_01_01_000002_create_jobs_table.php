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
        // Antrean job persisten: payload, antrean tujuan, jumlah percobaan, serta waktu reservasi dan ketersediaan.
        Schema::create('jobs', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // Nama antrean tempat job diproses.
            $table->string('queue')->index();
            // Data serialisasi untuk sesi, job, atau riwayat sesuai tabel induk.
            $table->longText('payload');
            // Jumlah percobaan eksekusi job yang sudah dilakukan.
            $table->unsignedSmallInteger('attempts');
            // Waktu job diambil worker; null menandakan belum direservasi.
            $table->unsignedInteger('reserved_at')->nullable();
            // Waktu paling awal job dapat diambil worker.
            $table->unsignedInteger('available_at');
            // Waktu pembuatan atau pengantrean dalam format kolom yang ditentukan.
            $table->unsignedInteger('created_at');
        });

        // Ringkasan batch job: total, sisa, kegagalan, opsi, serta waktu pembatalan dan penyelesaian.

        Schema::create('job_batches', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->string('id')->primary();
            // Nama tampilan entitas.
            $table->string('name');
            // Jumlah seluruh job dalam batch.
            $table->integer('total_jobs');
            // Jumlah job batch yang belum selesai.
            $table->integer('pending_jobs');
            // Jumlah job batch yang gagal.
            $table->integer('failed_jobs');
            // Daftar ID job batch yang gagal.
            $table->longText('failed_job_ids');
            // Opsi tambahan eksekusi batch yang diserialisasi.
            $table->mediumText('options')->nullable();
            // Waktu batch dibatalkan; null bila belum dibatalkan.
            $table->integer('cancelled_at')->nullable();
            // Waktu pembuatan atau pengantrean dalam format kolom yang ditentukan.
            $table->integer('created_at');
            // Waktu eksekusi selesai; null selama belum selesai.
            $table->integer('finished_at')->nullable();
        });

        // Arsip job gagal: identitas unik, koneksi, antrean, payload, exception, dan waktu kegagalan.

        Schema::create('failed_jobs', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // Identitas unik job gagal untuk pencarian atau retry.
            $table->string('uuid')->unique();
            // Nama koneksi antrean yang dipakai job gagal.
            $table->string('connection');
            // Nama antrean tempat job diproses.
            $table->string('queue');
            // Data serialisasi untuk sesi, job, atau riwayat sesuai tabel induk.
            $table->longText('payload');
            // Rincian exception untuk diagnosis kegagalan job.
            $table->longText('exception');
            // Waktu kegagalan; menggunakan waktu database saat baris dibuat.
            $table->timestamp('failed_at')->useCurrent();

            // Indeks gabungan mempercepat pencarian berdasarkan kolom yang disebutkan.

            $table->index(['connection', 'queue', 'failed_at']);
        });
    }

    /**
     * Hapus tabel yang dibuat migrasi ini ketika rollback dijalankan.
     */
    public function down(): void
    {
        Schema::dropIfExists('jobs');
        Schema::dropIfExists('job_batches');
        Schema::dropIfExists('failed_jobs');
    }
};
