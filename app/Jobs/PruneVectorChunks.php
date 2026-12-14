<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Documents\QdrantService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Menghapus hanya point chunk lama sehingga indeks pengganti tidak ikut terhapus. */
class PruneVectorChunks implements ShouldQueue
{
    use Queueable;

    // Batas jumlah percobaan job sebelum dinyatakan gagal.
    public int $tries = 5;

    /** @param list<array{id: int, embedding_model: string, embedding_dimensions: int}> $chunks */
    // Simpan identitas point, model, dan dimensi chunk lama untuk memilih koleksi yang tepat.
    public function __construct(public array $chunks) {}

    /** @return list<int> */
    // Beri jeda retry bertahap untuk pembersihan yang gagal sementara.
    public function backoff(): array
    {
        return [10, 30, 120, 300];
    }

    // Delegasikan penghapusan ID point eksplisit pada layanan Qdrant.
    public function handle(QdrantService $qdrant): void
    {
        if (config('ai.text_index_only', false)) {
            return;
        }
        $qdrant->deleteChunks($this->chunks);
    }
}
