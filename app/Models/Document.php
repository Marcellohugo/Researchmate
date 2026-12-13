<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Mewakili PDF privat milik proyek beserta identitas berkas dan kemajuan ekstraksi serta pengindeksannya.
 * Atribut Fillable membatasi kolom yang boleh diisi melalui pengisian massal Eloquent.
 *
 * @property int $id Identitas unik rekaman.
 * @property int $project_id Identitas proyek pemilik data.
 * @property int|null $paper_id Identitas artikel sumber.
 * @property string $original_filename Nama asli PDF untuk tampilan dan unduhan.
 * @property string $storage_path Lokasi relatif berkas pada penyimpanan privat.
 * @property string $mime_type Jenis media berkas yang disimpan.
 * @property int $file_size Ukuran berkas dalam byte.
 * @property string $file_hash Sidik SHA-256 berkas untuk mendeteksi unggahan duplikat.
 * @property string $extraction_status Tahap ekstraksi atau pengindeksan PDF.
 * @property int|null $page_count Jumlah halaman hasil pembacaan PDF.
 * @property string|null $error_message Pesan kesalahan terakhir untuk pemantauan.
 * @property Carbon|null $created_at Waktu rekaman dibuat oleh Eloquent.
 * @property Carbon|null $updated_at Waktu perubahan terakhir oleh Eloquent.
 * @property-read ResearchProject $project Mengambil proyek pemilik PDF privat ini.
 * @property-read Paper|null $paper Mengambil metadata artikel yang diwakili PDF.
 * @property-read Collection<int, PaperChunk> $chunks Mengambil potongan teks hasil ekstraksi dan pengindeksan PDF.
 * @property-read Collection<int, ClaimEvidence> $evidence Mengambil bukti klaim yang bergantung pada dokumen ini.
 */
#[Fillable(['project_id', 'paper_id', 'original_filename', 'storage_path', 'mime_type', 'file_size', 'file_hash', 'extraction_status', 'page_count', 'error_message'])]
class Document extends Model
{
    // PDF baru menunggu ekstraksi sampai pekerjaan antrean memprosesnya.
    protected $attributes = [
        'extraction_status' => 'pending',
    ];

    /**
     * Mengubah ukuran berkas dan jumlah halaman menjadi integer saat model dibaca.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'page_count' => 'integer',
        ];
    }

    /**
     * Mengambil proyek pemilik PDF privat ini.
     *
     * @return BelongsTo<ResearchProject, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(ResearchProject::class, 'project_id');
    }

    /**
     * Mengambil metadata artikel yang diwakili PDF.
     *
     * @return BelongsTo<Paper, $this>
     */
    public function paper(): BelongsTo
    {
        return $this->belongsTo(Paper::class, 'paper_id');
    }

    /**
     * Mengambil potongan teks hasil ekstraksi dan pengindeksan PDF.
     *
     * @return HasMany<PaperChunk, $this>
     */
    public function chunks(): HasMany
    {
        return $this->hasMany(PaperChunk::class, 'document_id');
    }

    /**
     * Mengambil bukti klaim yang bergantung pada dokumen ini.
     *
     * @return HasMany<ClaimEvidence, $this>
     */
    public function evidence(): HasMany
    {
        return $this->hasMany(ClaimEvidence::class, 'document_id');
    }
}
