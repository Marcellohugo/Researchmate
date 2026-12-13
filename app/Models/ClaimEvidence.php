<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Menghubungkan klaim dengan artikel, dokumen, dan potongan teks asli yang menjadi bukti pendukung atau penyangkal.
 * Atribut Fillable membatasi kolom yang boleh diisi melalui pengisian massal Eloquent.
 *
 * @property int $id Identitas unik rekaman.
 * @property int $claim_id Identitas klaim yang diberi bukti.
 * @property int $paper_id Identitas artikel sumber.
 * @property int|null $document_id Identitas PDF sumber.
 * @property int|null $chunk_id Identitas potongan teks sumber.
 * @property string $evidence_text Teks bukti yang dihubungkan dengan klaim.
 * @property string $support_type Jenis hubungan bukti terhadap klaim.
 * @property Carbon|null $created_at Waktu rekaman dibuat oleh Eloquent.
 * @property Carbon|null $updated_at Waktu perubahan terakhir oleh Eloquent.
 * @property-read Claim $claim Mengambil klaim yang didukung atau disangkal bukti ini.
 * @property-read Paper $paper Mengambil artikel sumber bukti.
 * @property-read Document|null $document Mengambil PDF sumber bila bukti berasal dari dokumen lokal.
 * @property-read PaperChunk|null $chunk Mengambil potongan teks asli bila bukti memiliki lokasi yang dapat ditelusuri.
 */
#[Fillable(['claim_id', 'paper_id', 'document_id', 'chunk_id', 'evidence_text', 'support_type'])]
class ClaimEvidence extends Model
{
    // Nama tabel ditetapkan eksplisit karena tidak mengikuti bentuk jamak bawaan Eloquent.
    protected $table = 'claim_evidence';

    /**
     * Mengambil klaim yang didukung atau disangkal bukti ini.
     *
     * @return BelongsTo<Claim, $this>
     */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class, 'claim_id');
    }

    /**
     * Mengambil artikel sumber bukti.
     *
     * @return BelongsTo<Paper, $this>
     */
    public function paper(): BelongsTo
    {
        return $this->belongsTo(Paper::class, 'paper_id');
    }

    /**
     * Mengambil PDF sumber bila bukti berasal dari dokumen lokal.
     *
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    /**
     * Mengambil potongan teks asli bila bukti memiliki lokasi yang dapat ditelusuri.
     *
     * @return BelongsTo<PaperChunk, $this>
     */
    public function chunk(): BelongsTo
    {
        return $this->belongsTo(PaperChunk::class, 'chunk_id');
    }
}
