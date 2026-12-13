<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Menyimpan potongan teks PDF beserta lokasi sumber dan identitas model embedding untuk penelusuran bukti.
 * Atribut Fillable membatasi kolom yang boleh diisi melalui pengisian massal Eloquent.
 *
 * @property int $id Identitas unik rekaman.
 * @property int $document_id Identitas PDF sumber.
 * @property int $chunk_index Urutan potongan teks dalam PDF.
 * @property int|null $page_number Nomor halaman sumber potongan.
 * @property string|null $section_name Nama bagian dokumen bila dapat dikenali.
 * @property string $content Isi pesan atau teks potongan sumber sesuai model.
 * @property string|null $embedding Representasi vektor potongan teks yang disimpan.
 * @property string|null $embedding_model Nama model pembuat vektor.
 * @property int|null $embedding_dimensions Jumlah dimensi vektor untuk menjaga kesesuaian indeks.
 * @property Carbon|null $created_at Waktu rekaman dibuat oleh Eloquent.
 * @property Carbon|null $updated_at Waktu perubahan terakhir oleh Eloquent.
 * @property-read Document $document Mengambil dokumen sumber potongan teks.
 * @property-read Collection<int, ClaimEvidence> $evidence Mengambil bukti klaim yang menggunakan potongan teks ini.
 */
#[Fillable(['document_id', 'chunk_index', 'page_number', 'section_name', 'content', 'embedding', 'embedding_model', 'embedding_dimensions'])]
class PaperChunk extends Model
{
    /**
     * Mengubah urutan potongan, nomor halaman, dan dimensi embedding menjadi integer.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'chunk_index' => 'integer',
            'page_number' => 'integer',
            'embedding_dimensions' => 'integer',
        ];
    }

    /**
     * Mengambil dokumen sumber potongan teks.
     *
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    /**
     * Mengambil bukti klaim yang menggunakan potongan teks ini.
     *
     * @return HasMany<ClaimEvidence, $this>
     */
    public function evidence(): HasMany
    {
        return $this->hasMany(ClaimEvidence::class, 'chunk_id');
    }
}
