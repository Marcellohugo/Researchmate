<?php

namespace App\Models;

use Database\Factories\AgentStepFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Mencatat satu langkah agen beserta masukan, keluaran, durasi, dan kegagalannya dalam sebuah eksekusi riset.
 * Atribut Fillable membatasi kolom yang boleh diisi melalui pengisian massal Eloquent.
 *
 * @property int $id Identitas unik rekaman.
 * @property int $run_id Identitas eksekusi riset terkait.
 * @property string $agent_name Nama agen yang menjalankan langkah.
 * @property string $step_name Nama langkah yang dipantau.
 * @property string $status Status pemrosesan rekaman.
 * @property array<string, mixed>|null $input_payload Data masukan langkah dalam bentuk terstruktur.
 * @property array<string, mixed>|null $output_payload Hasil langkah dalam bentuk terstruktur.
 * @property string|null $error_message Pesan kesalahan terakhir untuk pemantauan.
 * @property int|null $duration_ms Lama langkah berjalan dalam milidetik.
 * @property Carbon|null $started_at Waktu pemrosesan mulai.
 * @property Carbon|null $completed_at Waktu langkah selesai.
 * @property Carbon|null $created_at Waktu rekaman dibuat oleh Eloquent.
 * @property Carbon|null $updated_at Waktu perubahan terakhir oleh Eloquent.
 * @property-read ResearchRun $run Mengambil eksekusi riset yang memiliki langkah agen ini.
 * @property-read Collection<int, ToolExecutionLog> $logs
 * @property-read Collection<int, ToolExecutionLog> $toolExecutionLogs
 */
#[Fillable(['run_id', 'agent_name', 'step_name', 'status', 'input_payload', 'output_payload', 'error_message', 'duration_ms', 'started_at', 'completed_at'])]
class AgentStep extends Model
{
    /** @use HasFactory<AgentStepFactory> */
    use HasFactory;

    // Langkah baru menunggu giliran sebelum agen memulai pemrosesan.
    protected $attributes = [
        'status' => 'pending',
    ];

    /**
     * Mengubah payload JSON menjadi array, durasi menjadi integer, dan waktu langkah menjadi objek tanggal.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'input_payload' => 'array',
            'output_payload' => 'array',
            'duration_ms' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Mengambil eksekusi riset yang memiliki langkah agen ini.
     *
     * @return BelongsTo<ResearchRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ResearchRun::class, 'run_id');
    }

    /** @return MorphMany<ToolExecutionLog, $this> */
    public function logs(): MorphMany
    {
        return $this->morphMany(ToolExecutionLog::class, 'loggable');
    }

    /** @return HasMany<ToolExecutionLog, $this> */
    public function toolExecutionLogs(): HasMany
    {
        return $this->hasMany(ToolExecutionLog::class);
    }
}
