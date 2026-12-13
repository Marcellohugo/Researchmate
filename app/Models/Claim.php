<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Menyimpan klaim hasil sintesis dan status verifikasinya, dengan bukti yang dapat ditelusuri kembali ke sumber.
 * Atribut Fillable membatasi kolom yang boleh diisi melalui pengisian massal Eloquent.
 *
 * @property int $id Identitas unik rekaman.
 * @property int $project_id Identitas proyek pemilik data.
 * @property int $run_id Identitas eksekusi riset terkait.
 * @property string $claim_text Isi pernyataan yang harus diverifikasi.
 * @property string $verification_status Hasil pemeriksaan dukungan bukti klaim.
 * @property Carbon|null $created_at Waktu rekaman dibuat oleh Eloquent.
 * @property Carbon|null $updated_at Waktu perubahan terakhir oleh Eloquent.
 * @property-read ResearchProject $project Mengambil proyek pemilik klaim.
 * @property-read ResearchRun $run Mengambil eksekusi yang menghasilkan klaim.
 * @property-read Collection<int, ClaimEvidence> $evidence Mengambil seluruh bukti yang digunakan untuk memverifikasi klaim.
 */
#[Fillable(['project_id', 'run_id', 'claim_text', 'verification_status'])]
class Claim extends Model
{
    // Klaim baru belum dianggap memiliki bukti yang cukup sebelum diverifikasi.
    protected $attributes = [
        'verification_status' => 'insufficient_evidence',
    ];

    /**
     * Mengambil proyek pemilik klaim.
     *
     * @return BelongsTo<ResearchProject, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(ResearchProject::class, 'project_id');
    }

    /**
     * Mengambil eksekusi yang menghasilkan klaim.
     *
     * @return BelongsTo<ResearchRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ResearchRun::class, 'run_id');
    }

    /**
     * Mengambil seluruh bukti yang digunakan untuk memverifikasi klaim.
     *
     * @return HasMany<ClaimEvidence, $this>
     */
    public function evidence(): HasMany
    {
        return $this->hasMany(ClaimEvidence::class, 'claim_id');
    }
}
