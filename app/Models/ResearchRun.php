<?php

namespace App\Models;

use Database\Factories\ResearchRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Mencatat satu eksekusi alur riset beserta tahap terakhir dan checkpoint yang diperlukan untuk melanjutkannya.
 * Atribut Fillable membatasi kolom yang boleh diisi melalui pengisian massal Eloquent.
 *
 * @property int $id Identitas unik rekaman.
 * @property int $project_id Identitas proyek pemilik data.
 * @property string $status Status pemrosesan rekaman.
 * @property string $current_stage Tahap alur yang sedang atau terakhir dijalankan.
 * @property array<string, mixed>|null $research_plan Rencana riset terstruktur yang dibuat agen perencana.
 * @property array<string, mixed>|null $workflow_state Checkpoint alur untuk pemulihan dan pelanjutan.
 * @property int $retry_count Jumlah percobaan ulang eksekusi.
 * @property Carbon|null $started_at Waktu pemrosesan mulai.
 * @property Carbon|null $finished_at Waktu eksekusi berakhir.
 * @property Carbon|null $created_at Waktu rekaman dibuat oleh Eloquent.
 * @property Carbon|null $updated_at Waktu perubahan terakhir oleh Eloquent.
 * @property-read ResearchProject $project Mengambil proyek yang menjalankan alur riset ini.
 * @property-read Collection<int, AgentStep> $steps Mengambil langkah agen untuk pemantauan proses.
 * @property-read Collection<int, ResearchGap> $gaps Mengambil kandidat celah yang dihasilkan eksekusi ini.
 * @property-read Collection<int, Claim> $claims Mengambil klaim yang dihasilkan dan diverifikasi pada eksekusi ini.
 * @property-read Collection<int, ResearchArtifact> $artifacts Mengambil berkas hasil riset yang terhubung dengan eksekusi ini.
 */
#[Fillable(['project_id', 'status', 'current_stage', 'research_plan', 'workflow_state', 'retry_count', 'started_at', 'finished_at'])]
class ResearchRun extends Model
{
    /** @use HasFactory<ResearchRunFactory> */
    use HasFactory;

    /** Persentase pekerjaan tersimpan; 100 hanya ditampilkan setelah hasil run selesai disimpan. */
    public function progressPercentage(): int
    {
        if ($this->status === 'completed') {
            return 100;
        }
        if ($this->status === 'pending') {
            return 0;
        }
        $completed = max(0, (int) data_get($this->workflow_state, 'analysis_progress.completed', 0));
        $total = (int) data_get($this->workflow_state, 'analysis_progress.total', 0);

        return $total > 0 ? min(99, (int) floor($completed * 100 / $total)) : 0;
    }

    /** @param Builder<ResearchRun> $query */
    public function scopeBlocking(Builder $query): void
    {
        $query->where(function (Builder $runs): void {
            $runs->where(function (Builder $legacy): void {
                $legacy->where(function (Builder $mode): void {
                    $mode->whereNull('workflow_state->execution_mode')->orWhere('workflow_state->execution_mode', '!=', 'independent');
                })->whereNotIn('status', ['completed', 'cancelled']);
            })->orWhere(function (Builder $independent): void {
                $independent->where('workflow_state->execution_mode', 'independent')
                    ->whereNotIn('status', ['completed', 'failed', 'cancelled']);
            });
        });
    }

    // Eksekusi baru belum dimulai dan belum pernah dicoba ulang.
    protected $attributes = [
        'status' => 'pending',
        'current_stage' => 'pending',
        'retry_count' => 0,
    ];

    /**
     * Mengubah rencana dan checkpoint JSON menjadi array, hitungan ulang menjadi integer, serta waktu menjadi objek tanggal.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'research_plan' => 'array',
            'workflow_state' => 'array',
            'retry_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * Mengambil proyek yang menjalankan alur riset ini.
     *
     * @return BelongsTo<ResearchProject, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(ResearchProject::class, 'project_id');
    }

    /**
     * Mengambil langkah agen untuk pemantauan proses.
     *
     * @return HasMany<AgentStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(AgentStep::class, 'run_id');
    }

    /**
     * Mengambil kandidat celah yang dihasilkan eksekusi ini.
     *
     * @return HasMany<ResearchGap, $this>
     */
    public function gaps(): HasMany
    {
        return $this->hasMany(ResearchGap::class, 'run_id');
    }

    /**
     * Mengambil klaim yang dihasilkan dan diverifikasi pada eksekusi ini.
     *
     * @return HasMany<Claim, $this>
     */
    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class, 'run_id');
    }

    /**
     * Mengambil berkas hasil riset yang terhubung dengan eksekusi ini.
     *
     * @return HasMany<ResearchArtifact, $this>
     */
    public function artifacts(): HasMany
    {
        return $this->hasMany(ResearchArtifact::class, 'run_id');
    }
}
