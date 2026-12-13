<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Document;
use App\Services\Documents\EmbeddingService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Job unik per dokumen untuk ekstraksi PDF serta penggantian indeks embedding yang dapat dicoba ulang. */
class ProcessDocument implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    // Batas jumlah percobaan job sebelum dinyatakan gagal.
    public int $tries = 3;

    // Batas durasi satu eksekusi worker, dalam detik.
    public int $timeout = 1800;

    // Masa berlaku kunci job unik, dalam detik.
    public int $uniqueFor = 6000;

    // Bawa ID dokumen dan pilihan pengindeksan ulang paksa ke antrean.
    public function __construct(public int $documentId, public bool $forceReindex = false) {}

    // Cegah pekerjaan indeks duplikat untuk dokumen yang sama.
    public function uniqueId(): string
    {
        return 'document-index-'.$this->documentId;
    }

    /** @return list<int> */
    // Tunda retry 10 lalu 30 detik agar gangguan layanan tidak langsung dibanjiri permintaan.
    public function backoff(): array
    {
        return [10, 30];
    }

    // Lewati dokumen hilang/selesai, tandai processing, dan delegasikan pemrosesan dengan pencatatan kegagalan.
    public function handle(EmbeddingService $service): void
    {
        $document = Document::query()->find($this->documentId);
        if ($document === null || $document->extraction_status === 'indexed') {
            return;
        }
        // Status processing ditulis sebelum parsing; service mempertahankan indeks lama sampai pengganti siap.
        $document->update(['extraction_status' => 'processing', 'error_message' => null]);
        try {
            $service->process($document, $this->forceReindex);
        } catch (Throwable $exception) {
            // Exception diteruskan untuk retry; jangan menandai indexed ketika proses gagal.
            $document->update(['extraction_status' => 'failed', 'error_message' => mb_substr($exception->getMessage(), 0, 2000)]);
            throw $exception;
        }
    }

    // Simpan status gagal akhir beserta pesan terbatas saat seluruh percobaan habis.
    public function failed(?Throwable $exception): void
    {
        Document::query()->whereKey($this->documentId)->update(['extraction_status' => 'failed', 'error_message' => mb_substr($exception?->getMessage() ?? 'Pekerjaan indeks gagal.', 0, 2000)]);
    }
}
