<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Menyimpan kandidat celah riset, dasar bukti, dan kebutuhan peninjauan manusia sebelum hasil dipakai.
 * Atribut Fillable membatasi kolom yang boleh diisi melalui pengisian massal Eloquent.
 *
 * @property int $id Identitas unik rekaman.
 * @property int $project_id Identitas proyek pemilik data.
 * @property int $run_id Identitas eksekusi riset terkait.
 * @property string $title Judul kandidat celah riset.
 * @property string $category Kategori kandidat celah riset.
 * @property string $description Uraian proyek atau kandidat celah riset sesuai model.
 * @property string|null $rationale Alasan kandidat celah diajukan.
 * @property string|null $proposed_question Usulan pertanyaan untuk penelitian lanjutan.
 * @property string|null $suggested_methodology Usulan metode untuk meneliti celah.
 * @property array<int|string, mixed>|null $supporting_evidence Rujukan bukti yang mendasari kandidat celah.
 * @property string $review_status Status peninjauan manusia terhadap kandidat celah.
 * @property Carbon|null $created_at Waktu rekaman dibuat oleh Eloquent.
 * @property Carbon|null $updated_at Waktu perubahan terakhir oleh Eloquent.
 * @property-read ResearchProject $project Mengambil proyek pemilik kandidat celah riset.
 * @property-read ResearchRun $run Mengambil eksekusi yang mengusulkan kandidat celah.
 */
#[Fillable(['project_id', 'run_id', 'title', 'category', 'description', 'rationale', 'proposed_question', 'suggested_methodology', 'supporting_evidence', 'review_status'])]
class ResearchGap extends Model
{
    // Kandidat selalu memerlukan tinjauan manusia saat pertama disimpan.
    protected $attributes = [
        'review_status' => 'needs_human_review',
    ];

    /**
     * Mengubah rincian bukti JSON menjadi array untuk peninjauan kandidat celah.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'supporting_evidence' => 'array',
        ];
    }

    /**
     * Mengambil proyek pemilik kandidat celah riset.
     *
     * @return BelongsTo<ResearchProject, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(ResearchProject::class, 'project_id');
    }

    /**
     * Mengambil eksekusi yang mengusulkan kandidat celah.
     *
     * @return BelongsTo<ResearchRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ResearchRun::class, 'run_id');
    }
}
