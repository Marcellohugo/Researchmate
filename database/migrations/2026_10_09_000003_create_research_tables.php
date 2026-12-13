<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Migrasi membuat tabel dan constraint; metode down menghapus struktur yang dibuat metode up.
return new class extends Migration
{
    public function up(): void
    {
        // Pengaturan proyek milik pengguna: pertanyaan, topik, filter literatur, mode, target, dan status.
        Schema::create('research_projects', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // Akun pemilik atau pelaku yang terkait dengan baris ini. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Judul proyek, artikel, celah, atau laporan pada tabel ini.
            $table->string('title');
            // Pertanyaan riset utama yang menjadi acuan agen dan pencarian.
            $table->text('research_question');
            // Topik proyek sebagai konteks penelusuran dan retrieval.
            $table->string('topic');
            // Penjelasan tambahan entitas bila tersedia.
            $table->text('description')->nullable();
            // Tujuan riset yang diberikan pengguna.
            $table->text('objectives')->nullable();
            // Kata kunci tambahan untuk penelusuran dan retrieval.
            $table->text('keywords')->nullable();
            // Bidang ilmu sebagai filter metadata literatur.
            $table->string('discipline')->nullable();
            // Batas awal tahun publikasi yang diinginkan.
            $table->unsignedSmallInteger('year_from')->nullable();
            // Batas akhir tahun publikasi yang diinginkan.
            $table->unsignedSmallInteger('year_to')->nullable();
            // Kode bahasa keluaran; bawaan bahasa Indonesia.
            $table->string('language', 10)->default('id');
            // Mode sumber riset; offline memakai dokumen lokal.
            $table->string('research_mode', 20)->default('offline');
            // Jumlah artikel sasaran sebelum dibatasi konfigurasi aplikasi.
            $table->unsignedSmallInteger('target_papers')->default(20);
            // Opsi proyek dalam JSONB agar struktur pengaturan dapat disimpan utuh.
            $table->jsonb('settings')->nullable();
            // Status proses yang dibaca antarmuka, job, atau workflow.
            $table->string('status', 40)->default('draft')->index();
            // Waktu created_at dan updated_at untuk pelacakan pembuatan serta perubahan.
            $table->timestamps();
            // Indeks gabungan mempercepat pencarian berdasarkan kolom yang disebutkan.
            $table->index(['user_id', 'updated_at']);
        });

        // Metadata artikel global yang dapat dipakai bersama oleh beberapa proyek.

        Schema::create('papers', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // DOI artikel; nilai unik mencegah metadata global ganda.
            $table->string('doi')->nullable()->unique();
            // Judul proyek, artikel, celah, atau laporan pada tabel ini.
            $table->text('title');
            // Abstrak asli dari metadata sumber.
            $table->text('abstract')->nullable();
            // Daftar penulis dalam bentuk JSONB.
            $table->jsonb('authors')->nullable();
            // Tahun terbit yang diketahui; boleh kosong bila metadata tidak tersedia.
            $table->unsignedSmallInteger('publication_year')->nullable()->index();
            // Nama jurnal atau wadah publikasi.
            $table->string('journal_name')->nullable();
            // URL halaman sumber artikel.
            $table->text('source_url')->nullable();
            // ID unik artikel dari OpenAlex untuk deduplikasi metadata.
            $table->string('openalex_id')->nullable()->unique();
            // Nama penyedia metadata; upload menandai artikel dari dokumen lokal.
            $table->string('metadata_source')->default('upload');
            // Status pemeriksaan metadata sebelum dipakai sebagai rujukan.
            $table->string('metadata_verification_status')->default('metadata_unverified');
            // Waktu created_at dan updated_at untuk pelacakan pembuatan serta perubahan.
            $table->timestamps();
        });

        // Tabel penghubung proyek-artikel untuk pemilihan, sumber penambahan, dan status analisis.

        Schema::create('project_papers', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // ID proyek terkait; foreign key menjaga keberadaan proyek induk. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('project_id')->constrained('research_projects')->cascadeOnDelete();
            // ID artikel terkait; foreign key menjaga keberadaan metadata artikel. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('paper_id')->constrained()->cascadeOnDelete();
            // Skor relevansi artikel khusus pada proyek.
            $table->decimal('relevance_score', 8, 5)->nullable();
            // Menandai artikel yang dipilih untuk dianalisis.
            $table->boolean('is_selected')->default(false);
            // Status analisis artikel khusus pada proyek ini.
            $table->string('analysis_status')->default('pending');
            // Waktu created_at dan updated_at untuk pelacakan pembuatan serta perubahan.
            $table->timestamps();
            // Constraint unik mencegah kombinasi identitas yang sama tersimpan dua kali.
            $table->unique(['project_id', 'paper_id']);
        });

        // Berkas sumber privat milik proyek: path, hash deduplikasi, hasil ekstraksi, dan status indeks.

        Schema::create('documents', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // ID proyek terkait; foreign key menjaga keberadaan proyek induk. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('project_id')->constrained('research_projects')->cascadeOnDelete();
            // ID artikel terkait; foreign key menjaga keberadaan metadata artikel. Penghapusan induk mengosongkan relasi agar riwayat tetap ada.
            $table->foreignId('paper_id')->nullable()->constrained()->nullOnDelete();
            // Nama berkas asli unggahan untuk ditampilkan kepada pengguna.
            $table->string('original_filename');
            // Path berkas relatif pada disk privat aplikasi.
            $table->string('storage_path');
            // Jenis MIME berkas sumber.
            $table->string('mime_type', 100);
            // Ukuran berkas unggahan dalam byte.
            $table->unsignedBigInteger('file_size');
            // Hash konten untuk mendeteksi unggahan duplikat.
            $table->string('file_hash', 64);
            // Status pemrosesan PDF dan ketersediaannya untuk retrieval.
            $table->string('extraction_status')->default('pending')->index();
            // Jumlah halaman yang diketahui setelah parsing PDF.
            $table->unsignedInteger('page_count')->nullable();
            // Ringkasan kegagalan untuk pemantauan dan pemulihan.
            $table->text('error_message')->nullable();
            // Waktu created_at dan updated_at untuk pelacakan pembuatan serta perubahan.
            $table->timestamps();
            // Constraint unik mencegah kombinasi identitas yang sama tersimpan dua kali.
            $table->unique(['project_id', 'file_hash']);
        });

        // Potongan teks dokumen beserta lokasi halaman, urutan, embedding, model, dan dimensi vektornya.

        Schema::create('paper_chunks', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // ID dokumen sumber; relasi menghubungkan potongan atau bukti ke PDF. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            // Nomor urut potongan teks di dalam dokumen.
            $table->unsignedInteger('chunk_index');
            // Nomor halaman sumber kutipan.
            $table->unsignedInteger('page_number')->nullable();
            // Judul bagian sumber yang terdeteksi saat pemotongan teks.
            $table->string('section_name')->nullable();
            // Teks potongan atau pesan yang disimpan tanpa mengganti sumber aslinya.
            $table->longText('content');
            // Vektor embedding tersimpan untuk membangun kembali indeks Qdrant.
            $table->text('embedding')->nullable();
            // Nama model yang menghasilkan embedding agar indeks model berbeda terpisah.
            $table->string('embedding_model')->nullable();
            // Jumlah komponen vektor untuk memeriksa kecocokan indeks.
            $table->unsignedInteger('embedding_dimensions')->nullable();
            // Waktu created_at dan updated_at untuk pelacakan pembuatan serta perubahan.
            $table->timestamps();
            // Constraint unik mencegah kombinasi identitas yang sama tersimpan dua kali.
            $table->unique(['document_id', 'chunk_index']);
        });

        // Riwayat eksekusi workflow: tahap aktif, rencana, checkpoint, retry, serta waktu mulai dan selesai.

        Schema::create('research_runs', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // ID proyek terkait; foreign key menjaga keberadaan proyek induk. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('project_id')->constrained('research_projects')->cascadeOnDelete();
            // Status proses yang dibaca antarmuka, job, atau workflow.
            $table->string('status')->default('pending')->index();
            // Tahap workflow yang dijalankan atau menunggu dilanjutkan.
            $table->string('current_stage')->default('pending');
            // Rencana terstruktur yang dihasilkan agen perencana.
            $table->jsonb('research_plan')->nullable();
            // Checkpoint keluaran tahap, revisi, serta riwayat error dalam JSONB.
            $table->jsonb('workflow_state')->nullable();
            // Jumlah kegagalan berurutan pada tahap aktif.
            $table->unsignedSmallInteger('retry_count')->default(0);
            // Waktu eksekusi mulai; null sebelum berjalan.
            $table->timestamp('started_at')->nullable();
            // Waktu eksekusi selesai; null selama belum selesai.
            $table->timestamp('finished_at')->nullable();
            // Waktu created_at dan updated_at untuk pelacakan pembuatan serta perubahan.
            $table->timestamps();
        });

        // Checkpoint langkah agen: input, output, status, error, dan durasi untuk monitor serta pemulihan.

        Schema::create('agent_steps', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // ID eksekusi workflow agar hasil dan checkpoint terikat ke riwayat yang benar. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('run_id')->constrained('research_runs')->cascadeOnDelete();
            // Nama agen pelaksana langkah.
            $table->string('agent_name');
            // Nama checkpoint untuk mengenali tahap, batch, atau revisi.
            $table->string('step_name');
            // Status proses yang dibaca antarmuka, job, atau workflow.
            $table->string('status')->default('pending');
            // Data masukan terstruktur yang diberikan kepada agen.
            $table->jsonb('input_payload')->nullable();
            // Hasil agen yang dapat dipakai ulang saat pemulihan.
            $table->jsonb('output_payload')->nullable();
            // Ringkasan kegagalan untuk pemantauan dan pemulihan.
            $table->text('error_message')->nullable();
            // Durasi eksekusi langkah dalam milidetik.
            $table->unsignedBigInteger('duration_ms')->nullable();
            // Waktu eksekusi mulai; null sebelum berjalan.
            $table->timestamp('started_at')->nullable();
            // Waktu langkah selesai; null selama belum selesai.
            $table->timestamp('completed_at')->nullable();
            // Waktu created_at dan updated_at untuk pelacakan pembuatan serta perubahan.
            $table->timestamps();
            // Indeks gabungan mempercepat pencarian berdasarkan kolom yang disebutkan.
            $table->index(['run_id', 'agent_name', 'step_name']);
        });

        // Hasil analisis terstruktur per pasangan proyek dan artikel pada skema awal.

        Schema::create('paper_analyses', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // ID proyek terkait; foreign key menjaga keberadaan proyek induk. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('project_id')->constrained('research_projects')->cascadeOnDelete();
            // ID artikel terkait; foreign key menjaga keberadaan metadata artikel. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('paper_id')->constrained()->cascadeOnDelete();
            // Objek JSONB analisis artikel yang sudah divalidasi.
            $table->jsonb('structured_analysis');
            // Tingkat akses atau kebutuhan tinjauan sumber analisis.
            $table->string('evidence_level');
            // Nama model pembuat analisis untuk pelacakan hasil.
            $table->string('analysis_model');
            // Waktu created_at dan updated_at untuk pelacakan pembuatan serta perubahan.
            $table->timestamps();
            // Constraint unik mencegah kombinasi identitas yang sama tersimpan dua kali.
            $table->unique(['project_id', 'paper_id']);
        });

        // Kandidat celah riset beserta alasan, usulan pertanyaan/metode, bukti, dan status tinjauan.

        Schema::create('research_gaps', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // ID proyek terkait; foreign key menjaga keberadaan proyek induk. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('project_id')->constrained('research_projects')->cascadeOnDelete();
            // ID eksekusi workflow agar hasil dan checkpoint terikat ke riwayat yang benar. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('run_id')->constrained('research_runs')->cascadeOnDelete();
            // Judul proyek, artikel, celah, atau laporan pada tabel ini.
            $table->string('title');
            // Kategori kandidat celah riset.
            $table->string('category');
            // Penjelasan tambahan entitas bila tersedia.
            $table->text('description');
            // Alasan kandidat celah dianggap relevan dengan sumber.
            $table->text('rationale')->nullable();
            // Usulan pertanyaan riset lanjutan.
            $table->text('proposed_question')->nullable();
            // Usulan pendekatan penelitian untuk kandidat celah.
            $table->text('suggested_methodology')->nullable();
            // Referensi bukti, artikel pendukung, dan keterbatasan kandidat celah.
            $table->jsonb('supporting_evidence')->nullable();
            // Status yang mempertahankan kebutuhan peninjauan manusia.
            $table->string('review_status')->default('needs_human_review');
            // Waktu created_at dan updated_at untuk pelacakan pembuatan serta perubahan.
            $table->timestamps();
        });

        // Klaim sintesis milik proyek dan run, dengan status kecukupan atau verifikasi bukti.

        Schema::create('claims', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // ID proyek terkait; foreign key menjaga keberadaan proyek induk. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('project_id')->constrained('research_projects')->cascadeOnDelete();
            // ID eksekusi workflow agar hasil dan checkpoint terikat ke riwayat yang benar. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('run_id')->constrained('research_runs')->cascadeOnDelete();
            // Isi klaim yang disusun dari analisis sumber.
            $table->text('claim_text');
            // Status dukungan bukti atau hasil pemeriksaan klaim.
            $table->string('verification_status')->default('insufficient_evidence');
            // Waktu created_at dan updated_at untuk pelacakan pembuatan serta perubahan.
            $table->timestamps();
        });

        // Kutipan pendukung klaim; tautan dokumen/chunk boleh kosong saat sumber dihapus.

        Schema::create('claim_evidence', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // ID klaim yang didukung oleh baris bukti ini. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('claim_id')->constrained()->cascadeOnDelete();
            // ID artikel terkait; foreign key menjaga keberadaan metadata artikel. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('paper_id')->constrained()->cascadeOnDelete();
            // ID dokumen sumber; relasi menghubungkan potongan atau bukti ke PDF. Penghapusan induk mengosongkan relasi agar riwayat tetap ada.
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            // ID potongan kutipan; null jika potongan sumber sudah dihapus. Penghapusan induk mengosongkan relasi agar riwayat tetap ada.
            $table->foreignId('chunk_id')->nullable()->constrained('paper_chunks')->nullOnDelete();
            // Teks kutipan yang mendukung klaim.
            $table->text('evidence_text');
            // Jenis dukungan sumber, seperti dokumen atau abstrak.
            $table->string('support_type');
            // Waktu created_at dan updated_at untuk pelacakan pembuatan serta perubahan.
            $table->timestamps();
        });

        // Metadata laporan hasil ekspor dan path privat berkas yang dihasilkan.

        Schema::create('research_artifacts', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // ID proyek terkait; foreign key menjaga keberadaan proyek induk. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('project_id')->constrained('research_projects')->cascadeOnDelete();
            // ID eksekusi workflow agar hasil dan checkpoint terikat ke riwayat yang benar. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('run_id')->nullable()->constrained('research_runs')->cascadeOnDelete();
            // Judul proyek, artikel, celah, atau laporan pada tabel ini.
            $table->string('title')->nullable();
            // Jenis berkas laporan, misalnya Markdown, Word, atau PDF.
            $table->string('artifact_type');
            // Path berkas relatif pada disk privat aplikasi.
            $table->string('storage_path');
            // Waktu created_at dan updated_at untuk pelacakan pembuatan serta perubahan.
            $table->timestamps();
        });

        // Percakapan proyek: peran, isi, referensi sumber, status bukti, dan pesan error.

        Schema::create('research_messages', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // ID proyek terkait; foreign key menjaga keberadaan proyek induk. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('project_id')->constrained('research_projects')->cascadeOnDelete();
            // Peran pengirim pesan, seperti user atau assistant.
            $table->string('role', 20);
            // Teks potongan atau pesan yang disimpan tanpa mengganti sumber aslinya.
            $table->longText('content');
            // Daftar referensi sumber jawaban chat.
            $table->jsonb('source_references')->nullable();
            // Status proses yang dibaca antarmuka, job, atau workflow.
            $table->string('status')->default('pending');
            // Status kecukupan bukti jawaban.
            $table->string('evidence_status')->nullable();
            // Ringkasan kegagalan untuk pemantauan dan pemulihan.
            $table->text('error_message')->nullable();
            // Waktu created_at dan updated_at untuk pelacakan pembuatan serta perubahan.
            $table->timestamps();
        });

        // Jejak aksi proyek beserta pelaku opsional dan payload perubahan.

        Schema::create('project_history', function (Blueprint $table) {
            // ID utama yang bertambah otomatis untuk membedakan setiap baris.
            $table->id();
            // ID proyek terkait; foreign key menjaga keberadaan proyek induk. Penghapusan induk ikut menghapus baris ini.
            $table->foreignId('project_id')->constrained('research_projects')->cascadeOnDelete();
            // Akun pemilik atau pelaku yang terkait dengan baris ini. Penghapusan induk mengosongkan relasi agar riwayat tetap ada.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Nama aksi proyek yang dicatat dalam riwayat.
            $table->string('action');
            // Data serialisasi untuk sesi, job, atau riwayat sesuai tabel induk.
            $table->jsonb('payload')->nullable();
            // Waktu created_at dan updated_at untuk pelacakan pembuatan serta perubahan.
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Hapus tabel anak sebelum induk agar urutan rollback mengikuti ketergantungan foreign key.
        foreach (['project_history', 'research_messages', 'research_artifacts', 'claim_evidence', 'claims', 'research_gaps', 'paper_analyses', 'agent_steps', 'research_runs', 'paper_chunks', 'documents', 'project_papers', 'papers', 'research_projects'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
