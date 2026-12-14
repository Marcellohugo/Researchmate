<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\ProcessDocument;
use App\Models\ResearchProject;
use App\Services\AI\OllamaService;
use App\Services\Documents\QdrantService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Perintah indeks ulang proyek dengan persetujuan --force dan perlindungan pekerjaan yang sedang berjalan. */
class ReindexDocumentsCommand extends Command
{
    protected $signature = 'ai:reindex {project : ID proyek lokal} {--force : Setujui membangun ulang seluruh indeks proyek}';

    protected $description = 'Antrekan indeks ulang PDF setelah pergantian model atau dimensi embedding.';

    // Validasi proyek dan layanan, lalu antrekan setiap PDF setelah transaksi menandai dokumen queued.
    public function handle(OllamaService $ai, QdrantService $qdrant): int
    {
        // Penggantian indeks memerlukan pilihan force dari pemanggil, bukan persetujuan tersirat.
        if (! $this->option('force')) {
            $this->error('Gunakan --force untuk menyetujui indeks ulang. PDF asli tetap dipertahankan.');

            return self::FAILURE;
        }
        $project = ResearchProject::query()->find($this->argument('project'));
        if ($project === null) {
            $this->error('Proyek tidak ditemukan.');

            return self::FAILURE;
        }
        if ($project->runs()->blocking()->exists()) {
            $this->error('Batalkan atau selesaikan alur riset sebelum indeks ulang.');

            return self::FAILURE;
        }
        if ($project->documents()->whereIn('extraction_status', ['processing', 'queued'])->exists()) {
            $this->error('Tunggu pekerjaan dokumen aktif selesai sebelum indeks ulang.');

            return self::FAILURE;
        }
        try {
            // Pastikan model dan koleksi baru tersedia sebelum mengantrekan perubahan indeks.
            $mode = 'dengan indeks teks lokal';
            if (! config('ai.text_index_only', false)) {
                $embedding = $ai->generateEmbedding('Validasi model sebelum indeks ulang.');
                $qdrant->ensureCollection((string) config('ai.embed_model'), count($embedding));
                $mode = 'dengan model '.config('ai.embed_model').' ('.count($embedding).' dimensi)';
            }
            $ids = DB::transaction(function () use ($project) {
                // Periksa ulang pekerjaan aktif di bawah lock agar kondisi tidak berubah setelah pemeriksaan awal.
                $locked = ResearchProject::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
                if ($locked->runs()->blocking()->exists()
                    || $locked->documents()->whereIn('extraction_status', ['processing', 'queued'])->exists()) {
                    throw new \RuntimeException('Tunggu pekerjaan aktif selesai sebelum indeks ulang.');
                }
                $ids = $locked->documents()->pluck('id');
                $locked->documents()->update(['extraction_status' => 'queued', 'error_message' => null]);
                foreach ($ids as $id) {
                    // Dispatch setelah commit mencegah worker membaca dokumen sebelum status queued tersimpan.
                    ProcessDocument::dispatch((int) $id, true)->afterCommit();
                }

                return $ids;
            });
            $this->info(count($ids).' PDF diantrekan '.$mode.'. Indeks lama diganti secara atomik setelah tiap PDF berhasil.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
