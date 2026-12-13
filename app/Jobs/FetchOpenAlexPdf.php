<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Document;
use App\Services\Academic\OpenAlexFullTextService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class FetchOpenAlexPdf implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public int $uniqueFor = 240;

    public function __construct(public int $documentId) {}

    public function uniqueId(): string
    {
        return 'openalex-pdf-'.$this->documentId;
    }

    public function handle(OpenAlexFullTextService $service): void
    {
        $document = Document::query()->find($this->documentId);
        if ($document !== null && $document->extraction_status === 'downloading') {
            $service->fetch($document);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Document::query()->whereKey($this->documentId)->where('extraction_status', 'downloading')->update([
            'extraction_status' => 'failed',
            'error_message' => 'PDF belum berhasil diunduh. Coba lagi atau unggah PDF yang dapat Anda akses.',
        ]);
    }
}
