<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Menyimpan keanggotaan artikel dalam proyek, seleksi analisis, dan koreksi metadata yang khusus untuk proyek tersebut.
 * Atribut Fillable membatasi kolom yang boleh diisi melalui pengisian massal Eloquent.
 *
 * @property int $id Identitas unik rekaman.
 * @property int $project_id Identitas proyek pemilik data.
 * @property int $paper_id Identitas artikel sumber.
 * @property float|null $relevance_score Skor relevansi artikel terhadap proyek.
 * @property bool $is_selected Penanda artikel dipilih untuk dianalisis.
 * @property string $analysis_status Kemajuan analisis artikel dalam proyek.
 * @property array<string, mixed>|null $metadata_overrides Koreksi metadata yang hanya berlaku pada proyek ini.
 * @property Carbon|null $created_at Waktu rekaman dibuat oleh Eloquent.
 * @property Carbon|null $updated_at Waktu perubahan terakhir oleh Eloquent.
 * @property-read ResearchProject $project Mengambil proyek pemilik seleksi dan koreksi metadata.
 * @property-read Paper $paper Mengambil metadata dasar artikel yang terhubung ke proyek.
 */
#[Fillable(['project_id', 'paper_id', 'relevance_score', 'is_selected', 'analysis_status', 'metadata_overrides'])]
class ProjectPaper extends Model
{
    // Artikel baru belum dipilih dan analisisnya belum dimulai.
    protected $attributes = [
        'is_selected' => false,
        'analysis_status' => 'pending',
    ];

    /**
     * Mengubah skor menjadi float, seleksi menjadi boolean, dan koreksi metadata menjadi array.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'relevance_score' => 'float',
            'is_selected' => 'boolean',
            'metadata_overrides' => 'array',
        ];
    }

    /**
     * Mengambil proyek pemilik seleksi dan koreksi metadata.
     *
     * @return BelongsTo<ResearchProject, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(ResearchProject::class, 'project_id');
    }

    /**
     * Mengambil metadata dasar artikel yang terhubung ke proyek.
     *
     * @return BelongsTo<Paper, $this>
     */
    public function paper(): BelongsTo
    {
        return $this->belongsTo(Paper::class, 'paper_id');
    }
}
