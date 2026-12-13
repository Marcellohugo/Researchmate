<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Simpan koreksi metadata pada relasi proyek-artikel agar artikel global tidak berubah.
return new class extends Migration
{
    /** Tambahkan objek JSONB opsional berisi metadata suntingan khusus proyek. */
    public function up(): void
    {
        Schema::table('project_papers', function (Blueprint $table) {
            $table->jsonb('metadata_overrides')->nullable();
        });
    }

    /** Hapus kolom override saat rollback; nilai koreksi pada kolom ini ikut terhapus. */
    public function down(): void
    {
        Schema::table('project_papers', function (Blueprint $table) {
            $table->dropColumn('metadata_overrides');
        });
    }
};
