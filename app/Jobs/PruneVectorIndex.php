<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Documents\QdrantService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Membersihkan indeks Qdrant untuk dokumen atau proyek yang telah dihapus dengan retry antrean. */
class PruneVectorIndex implements ShouldQueue
{
    use Queueable;

    // Batas jumlah percobaan job sebelum dinyatakan gagal.
    public int $tries = 5;

    // Batas durasi satu eksekusi worker, dalam detik.
    public int $timeout = 1800;

    // Bawa ID proyek dan ID dokumen opsional tanpa memerlukan model yang sudah dihapus.
    public function __construct(public int $projectId, public ?int $documentId = null) {}

    /** @return list<int> */
    // Naikkan jeda retry bertahap hingga 300 detik jika Qdrant belum tersedia.
    public function backoff(): array
    {
        return [10, 30, 120, 300];
    }

    // Hapus indeks dokumen tertentu, atau seluruh indeks proyek jika dokumen tidak ditentukan.
    public function handle(QdrantService $qdrant): void
    {
        if (config('ai.text_index_only', false)) {
            return;
        }
        if ($this->documentId !== null) {
            $qdrant->deleteDocument($this->documentId);
        } else {
            $qdrant->deleteProject($this->projectId);
        }
    }
}
