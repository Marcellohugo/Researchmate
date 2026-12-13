<?php

declare(strict_types=1);

namespace App\Services\Documents;

use App\Models\Paper;
use App\Models\PaperChunk;
use App\Models\ResearchProject;
use Illuminate\Database\Eloquent\Collection;

/** Menyediakan seluruh potongan artikel yang sudah diindeks dan membaginya sesuai anggaran konteks analisis. */
class AnalysisSourceService
{
    /**
     * Mengambil potongan terurut milik artikel pada proyek ini serta menolak jumlah atau panjang yang melampaui anggaran.
     *
     * @return Collection<int, PaperChunk>
     */
    public function forPaper(ResearchProject $project, Paper $paper): Collection
    {
        $query = PaperChunk::query()->whereHas('document', fn ($query) => $query
            ->where('project_id', $project->id)->where('paper_id', $paper->id)->where('extraction_status', 'indexed'))
            ->orderBy('document_id')->orderBy('chunk_index');
        $limit = max(1, min(1000, (int) config('ai.max_document_chunks', 1000)));
        // Ambil satu chunk melebihi batas sebagai deteksi overflow; jangan diam-diam mengabaikan bagian akhir artikel.
        $chunks = $query->limit($limit + 1)->get(['id', 'document_id', 'page_number', 'section_name', 'content']);
        if ($chunks->count() > $limit) {
            throw new \RuntimeException('Artikel melampaui batas '.$limit.' potongan untuk analisis. Kurangi dokumen duplikat pada artikel ini.');
        }
        // Periksa total panjang dan ukuran chunk tunggal agar batas konteks tidak menyebabkan teks dipangkas saat inferensi.
        $lengths = $chunks->map(fn (PaperChunk $chunk): int => mb_strlen($chunk->content));
        if ($lengths->sum() > $limit * 1200 || ($lengths->max() ?? 0) > 14400) {
            throw new \RuntimeException('Teks artikel melampaui anggaran analisis. Indeks ulang PDF dengan ukuran potongan 1200 karakter atau kurangi dokumen duplikat.');
        }

        return $chunks;
    }

    /**
     * Membagi potongan menjadi batch maksimal 12 potongan atau 14.400 karakter tanpa memecah isi satu potongan.
     *
     * @param  Collection<int, PaperChunk>  $chunks
     * @return list<Collection<int, PaperChunk>>
     */
    public function batches(Collection $chunks): array
    {
        $batches = [];
        $batch = null;
        $characters = 0;
        foreach ($chunks as $chunk) {
            $length = mb_strlen($chunk->content);
            // Tutup batch ketika jumlah mencapai 12 atau tambahan chunk melewati 14400 karakter, lalu mulai batch baru.
            if ($batch !== null && ($batch->count() >= 12 || $characters + $length > 14400)) {
                $batches[] = $batch;
                $batch = null;
                $characters = 0;
            }
            if ($batch === null) {
                $batch = new Collection([$chunk]);
            } else {
                $batch->push($chunk);
            }
            $characters += $length;
        }
        if ($batch !== null) {
            $batches[] = $batch;
        }

        // Koleksi kosong tetap menghasilkan satu batch kosong untuk alur analisis abstrak tanpa PDF.
        return $batches === [] ? [$chunks] : $batches;
    }
}
