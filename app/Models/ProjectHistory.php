<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Mencatat perubahan proyek dan pelakunya agar pengaturan maupun peninjauan metadata dapat diaudit.
 * Atribut Fillable membatasi kolom yang boleh diisi melalui pengisian massal Eloquent.
 *
 * @property int $id Identitas unik rekaman.
 * @property int $project_id Identitas proyek pemilik data.
 * @property int|null $user_id Identitas pengguna pemilik atau pelaku perubahan.
 * @property string $action Nama tindakan yang dicatat dalam riwayat.
 * @property array<string, mixed>|null $payload Rincian tindakan, termasuk nilai sebelum dan sesudah bila tersedia.
 * @property Carbon|null $created_at Waktu rekaman dibuat oleh Eloquent.
 * @property Carbon|null $updated_at Waktu perubahan terakhir oleh Eloquent.
 * @property-read ResearchProject $project Mengambil proyek yang mengalami tindakan.
 * @property-read User|null $user Mengambil pengguna pelaku tindakan bila masih tersedia.
 */
#[Fillable(['project_id', 'user_id', 'action', 'payload'])]
class ProjectHistory extends Model
{
    // Nama tabel ditetapkan eksplisit karena tidak mengikuti bentuk jamak bawaan Eloquent.
    protected $table = 'project_history';

    /**
     * Mengubah rincian tindakan JSON menjadi array untuk membaca riwayat perubahan.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }

    /**
     * Mengambil proyek yang mengalami tindakan.
     *
     * @return BelongsTo<ResearchProject, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(ResearchProject::class, 'project_id');
    }

    /**
     * Mengambil pengguna pelaku tindakan bila masih tersedia.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
