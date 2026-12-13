<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Menyimpan hasil analisis terstruktur sebuah artikel dalam konteks proyek dan eksekusi tertentu.
 * Atribut Fillable membatasi kolom yang boleh diisi melalui pengisian massal Eloquent.
 *
 * @property int $id Identitas unik rekaman.
 * @property int $project_id Identitas proyek pemilik data.
 * @property int $paper_id Identitas artikel sumber.
 * @property int|null $run_id Identitas eksekusi riset terkait.
 * @property array<string, mixed> $structured_analysis Temuan analisis artikel yang disimpan sebagai data terstruktur.
 * @property string $evidence_level Tingkat kelengkapan sumber yang dianalisis.
 * @property string $analysis_model Model AI pembuat analisis.
 * @property Carbon|null $created_at Waktu rekaman dibuat oleh Eloquent.
 * @property Carbon|null $updated_at Waktu perubahan terakhir oleh Eloquent.
 * @property-read ResearchProject $project Mengambil proyek tempat analisis artikel dibuat.
 * @property-read Paper $paper Mengambil artikel yang dianalisis.
 * @property-read ResearchRun|null $run Mengambil eksekusi pembuat analisis bila identitasnya tersedia.
 */
#[Fillable(['project_id', 'paper_id', 'run_id', 'structured_analysis', 'evidence_level', 'analysis_model'])]
class PaperAnalysis extends Model
{
    /**
     * Mengubah hasil analisis JSON menjadi array yang dapat dibaca layanan dan tampilan.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'structured_analysis' => 'array',
        ];
    }

    /**
     * Mengambil proyek tempat analisis artikel dibuat.
     *
     * @return BelongsTo<ResearchProject, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(ResearchProject::class, 'project_id');
    }

    /**
     * Mengambil artikel yang dianalisis.
     *
     * @return BelongsTo<Paper, $this>
     */
    public function paper(): BelongsTo
    {
        return $this->belongsTo(Paper::class, 'paper_id');
    }

    /**
     * Mengambil eksekusi pembuat analisis bila identitasnya tersedia.
     *
     * @return BelongsTo<ResearchRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ResearchRun::class, 'run_id');
    }
}
