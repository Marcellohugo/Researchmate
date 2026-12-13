<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Mendaftarkan berkas hasil riset di penyimpanan privat beserta proyek dan eksekusi pembuatnya.
 * Atribut Fillable membatasi kolom yang boleh diisi melalui pengisian massal Eloquent.
 *
 * @property int $id Identitas unik rekaman.
 * @property int $project_id Identitas proyek pemilik data.
 * @property int|null $run_id Identitas eksekusi riset terkait.
 * @property string|null $title Judul laporan hasil ekspor.
 * @property string $artifact_type Jenis berkas hasil riset yang menentukan format unduhan.
 * @property string $storage_path Lokasi relatif berkas pada penyimpanan privat.
 * @property Carbon|null $created_at Waktu rekaman dibuat oleh Eloquent.
 * @property Carbon|null $updated_at Waktu perubahan terakhir oleh Eloquent.
 * @property-read ResearchProject $project Mengambil proyek pemilik berkas hasil riset.
 * @property-read ResearchRun|null $run Mengambil eksekusi penghasil berkas bila tersedia.
 */
#[Fillable(['project_id', 'run_id', 'title', 'artifact_type', 'storage_path'])]
class ResearchArtifact extends Model
{
    /**
     * Mengambil proyek pemilik berkas hasil riset.
     *
     * @return BelongsTo<ResearchProject, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(ResearchProject::class, 'project_id');
    }

    /**
     * Mengambil eksekusi penghasil berkas bila tersedia.
     *
     * @return BelongsTo<ResearchRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ResearchRun::class, 'run_id');
    }
}
