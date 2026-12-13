<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Menyimpan metadata artikel yang dapat dipakai beberapa proyek, termasuk DOI yang dinormalisasi saat disimpan.
 * Atribut Fillable membatasi kolom yang boleh diisi melalui pengisian massal Eloquent.
 *
 * @property int $id Identitas unik rekaman.
 * @property string|null $doi DOI artikel tanpa awalan URL atau label DOI.
 * @property string $title Judul artikel.
 * @property string|null $abstract Abstrak artikel dari metadata sumber.
 * @property array<int, mixed>|null $authors Daftar penulis artikel.
 * @property int|null $publication_year Tahun publikasi artikel.
 * @property string|null $journal_name Nama jurnal atau wadah publikasi.
 * @property string|null $source_url Tautan halaman sumber artikel.
 * @property string|null $pdf_url Tautan PDF akses terbuka dari penyedia metadata.
 * @property string|null $openalex_id Identitas artikel di OpenAlex.
 * @property string $metadata_source Asal metadata artikel.
 * @property string $metadata_verification_status Tingkat peninjauan atau verifikasi metadata.
 * @property Carbon|null $created_at Waktu rekaman dibuat oleh Eloquent.
 * @property Carbon|null $updated_at Waktu perubahan terakhir oleh Eloquent.
 * @property-read Collection<int, ResearchProject> $projects Mengambil proyek yang memakai artikel beserta status seleksi, relevansi, analisis, dan waktu relasinya.
 * @property-read Collection<int, Document> $documents Mengambil seluruh PDF yang dikaitkan dengan artikel.
 * @property-read Collection<int, PaperAnalysis> $analyses Mengambil hasil analisis artikel dari berbagai proyek atau eksekusi.
 * @property-read Collection<int, ClaimEvidence> $evidence Mengambil bukti klaim yang mengutip artikel ini.
 */
#[Fillable(['doi', 'title', 'abstract', 'authors', 'publication_year', 'journal_name', 'source_url', 'pdf_url', 'openalex_id', 'metadata_source', 'metadata_verification_status'])]
class Paper extends Model
{
    // Metadata bawaan berasal dari unggahan dan belum melalui verifikasi.
    protected $attributes = [
        'metadata_source' => 'upload',
        'metadata_verification_status' => 'metadata_unverified',
    ];

    /**
     * Mengubah daftar penulis JSON menjadi array dan tahun publikasi menjadi integer.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'authors' => 'array',
            'publication_year' => 'integer',
        ];
    }

    /**
     * Menyeragamkan DOI yang diisi langsung maupun melalui URL agar artikel dapat dibandingkan secara konsisten.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function doi(): Attribute
    {
        return Attribute::make(set: function (?string $value): ?string {
            // Nilai kosong yang memang tidak memiliki DOI tetap disimpan sebagai null.
            if ($value === null) {
                return null;
            }

            // Hapus awalan doi.org atau doi:, rapikan spasi, lalu samakan huruf menjadi kecil.
            $normalized = Str::lower(trim(preg_replace('/^(?:https?:\/\/(?:dx\.)?doi\.org\/|doi:\s*)/i', '', trim($value)) ?? $value));

            // DOI yang menjadi string kosong diperlakukan sebagai metadata yang belum tersedia.
            return $normalized === '' ? null : $normalized;
        });
    }

    /**
     * Mengambil proyek yang memakai artikel beserta status seleksi, relevansi, analisis, dan waktu relasinya.
     *
     * @return BelongsToMany<ResearchProject, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(ResearchProject::class, 'project_papers', 'paper_id', 'project_id')->withPivot(['id', 'is_selected', 'relevance_score', 'analysis_status'])->withTimestamps();
    }

    /**
     * Mengambil seluruh PDF yang dikaitkan dengan artikel.
     *
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'paper_id');
    }

    /**
     * Mengambil hasil analisis artikel dari berbagai proyek atau eksekusi.
     *
     * @return HasMany<PaperAnalysis, $this>
     */
    public function analyses(): HasMany
    {
        return $this->hasMany(PaperAnalysis::class, 'paper_id');
    }

    /**
     * Mengambil bukti klaim yang mengutip artikel ini.
     *
     * @return HasMany<ClaimEvidence, $this>
     */
    public function evidence(): HasMany
    {
        return $this->hasMany(ClaimEvidence::class, 'paper_id');
    }
}
