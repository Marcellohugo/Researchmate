<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Pastikan vektor sumber tersimpan sebagai teks JSON untuk pembangunan ulang indeks tanpa ekstensi database.
return new class extends Migration
{
    /** Ubah tipe kolom dengan cast teks agar nilai vektor yang sudah ada tetap dipertahankan. */
    public function up(): void
    {
        // Konversi ini khusus instalasi PostgreSQL lama. SQLite sejak awal menyimpan teks JSON.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE paper_chunks ALTER COLUMN embedding TYPE text USING embedding::text');
        }
    }

    /** Tidak perlu konversi balik karena skema awal juga memakai teks. */
    public function down(): void
    {
        // Teks juga tipe skema awal; pertahankan data tanpa menambahkan kebutuhan ekstensi.
    }
};
