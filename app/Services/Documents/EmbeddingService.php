<?php

declare(strict_types=1);

namespace App\Services\Documents;

use App\Jobs\PruneVectorChunks;
use App\Models\Document;
use App\Models\PaperChunk;
use App\Models\ResearchProject;
use App\Services\AI\OllamaService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Mengubah PDF privat menjadi potongan dan embedding, kemudian mengganti indeks beserta status bukti secara terkendali. */
class EmbeddingService
{
    /** Menyediakan pembaca PDF, pemotong teks, gateway embedding, pembatal validitas bukti, dan penyimpanan vektor. */
    public function __construct(private PdfParserService $parser, private DocumentChunkerService $chunker, private OllamaService $ai, private EvidenceInvalidationService $evidenceInvalidation, private QdrantService $qdrant) {}

    /** Membuat embedding bertahap dengan checkpoint cache lalu mengganti potongan dokumen dalam transaksi. */
    public function process(Document $document, bool $forceReindex = false): void
    {
        if ($document->project->runs()->blocking()->exists()) {
            throw new RuntimeException('Indeks tidak dapat diganti saat alur riset masih berjalan.');
        }
        // Batasi pekerjaan embedding hingga 1500 detik agar job sempat menyimpan checkpoint sebelum timeout worker.
        $deadline = microtime(true) + 1500;
        $pages = $this->parser->extract(Storage::disk('local')->path($document->storage_path));
        if ($pages === []) {
            throw new RuntimeException('PDF tidak memiliki teks yang dapat diekstrak.');
        }
        $chunks = $this->chunker->chunk($pages);
        if ($chunks === []) {
            throw new RuntimeException('Tidak ada potongan teks yang dapat diindeks.');
        }
        if (count($chunks) > (int) config('ai.max_document_chunks', 1000)) {
            throw new RuntimeException('PDF melewati batas aman jumlah potongan teks. Pisahkan dokumen menjadi berkas yang lebih kecil.');
        }
        $pageCount = max(array_column($pages, 'page_number'));
        if (config('ai.text_index_only', false)) {
            // Instalasi desktop dapat membaca PDF tanpa menyediakan layanan model dan indeks vektor.
            $this->replaceIndex($document, $chunks, $pageCount);

            return;
        }
        $model = (string) config('ai.embed_model');
        $vectors = [];
        $checkpointKeys = [];
        // Kirim batch delapan chunk; kunci cache mencakup file, model, dan isi teks agar retry hanya memakai hasil yang cocok.
        foreach (array_chunk($chunks, 8) as $batch) {
            $texts = array_column($batch, 'content');
            $key = 'document-embeddings:'.$document->id.':'.hash('sha256', json_encode([$document->file_hash, $model, $texts], JSON_THROW_ON_ERROR));
            $checkpointKeys[] = $key;
            $batchVectors = Cache::remember($key, now()->addDay(), function () use ($texts, $deadline): array {
                // Timeout setiap panggilan mengikuti sisa deadline; batch yang berhasil bertahan dalam cache selama 24 jam.
                $remaining = (int) floor($deadline - microtime(true));
                if ($remaining < 1) {
                    throw new RuntimeException('Batas waktu indeks tercapai. Batch yang berhasil disimpan untuk percobaan berikutnya.');
                }

                return $this->ai->generateEmbeddings($texts, min($remaining, (int) config('ai.ollama_timeout', 600)));
            });
            array_push($vectors, ...$batchVectors);
        }
        // Semua batch wajib memiliki dimensi identik; buang checkpoint tidak konsisten dan pertahankan indeks lama bila berbeda.
        $dimensions = count($vectors[0]);
        foreach ($vectors as $vector) {
            if (count($vector) !== $dimensions) {
                foreach ($checkpointKeys as $key) {
                    // Bersihkan checkpoint batch ketika tidak lagi aman atau diperlukan; data indeks lama tetap otoritatif hingga commit.
                    Cache::forget($key);
                }
                throw new RuntimeException('Dimensi embedding berubah antar kelompok teks. Indeks lama dipertahankan.');
            }
        }
        if (! $forceReindex && PaperChunk::query()->whereHas('document', fn ($q) => $q->where('project_id', $document->project_id))
            ->where('embedding_model', $model)->where('embedding_dimensions', '!=', $dimensions)->exists()) {
            throw new RuntimeException('Dimensi model berbeda dari indeks proyek. Jalankan ai:reindex dengan --force.');
        }
        $this->replaceIndex($document, $chunks, $pageCount, $model, $vectors);
        foreach ($checkpointKeys as $key) {
            Cache::forget($key);
        }
    }

    /**
     * Kedua mode mengganti teks dan memperbarui status bukti dalam satu transaksi.
     *
     * @param  list<array{chunk_index: int, page_number: int, section_name: ?string, content: string}>  $chunks
     * @param  list<list<float>>  $vectors
     */
    private function replaceIndex(Document $document, array $chunks, int $pageCount, ?string $model = null, array $vectors = []): void
    {
        DB::transaction(function () use ($document, $chunks, $vectors, $model, $pageCount): void {
            $project = ResearchProject::query()->whereKey($document->project_id)->lockForUpdate()->firstOrFail();
            if ($project->runs()->blocking()->exists()) {
                throw new RuntimeException('Indeks tidak dapat diganti saat alur riset masih berjalan.');
            }
            $locked = $project->documents()->lockForUpdate()->find($document->id);
            if ($locked === null) {
                throw new RuntimeException('Dokumen dihapus sebelum proses indeks selesai.');
            }
            // Simpan ID/model/dimensi point lama agar pembersihan setelah commit tidak menghapus point indeks pengganti.
            $oldChunks = [];
            foreach ($locked->chunks()->get(['id', 'embedding_model', 'embedding_dimensions']) as $oldChunk) {
                if ($oldChunk->embedding_model !== null && $oldChunk->embedding_dimensions !== null) {
                    $oldChunks[] = ['id' => $oldChunk->id, 'embedding_model' => $oldChunk->embedding_model, 'embedding_dimensions' => $oldChunk->embedding_dimensions];
                }
            }
            if ($locked->chunks()->exists()) {
                $this->evidenceInvalidation->invalidate($locked);
            }
            $locked->chunks()->delete();
            foreach ($chunks as $index => $chunk) {
                if ($model !== null) {
                    $chunk['embedding'] = json_encode($vectors[$index], JSON_THROW_ON_ERROR);
                    $chunk['embedding_model'] = $model;
                    $chunk['embedding_dimensions'] = count($vectors[$index]);
                }
                $locked->chunks()->create($chunk);
            }
            if ($model !== null) {
                // Kegagalan penulisan Qdrant membatalkan perubahan chunk dan sitasi bersama.
                $this->qdrant->upsertChunks($locked->chunks()->get());
            }
            $locked->update(['extraction_status' => 'indexed', 'page_count' => $pageCount, 'error_message' => null]);
            if ($model !== null && $oldChunks !== []) {
                PruneVectorChunks::dispatch($oldChunks)->afterCommit();
            }
        });
    }
}
