<?php

namespace App\Models;

use Database\Factories\ResearchProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Menjadi induk data riset milik pengguna: pengaturan, artikel, dokumen, eksekusi, bukti, percakapan, dan hasil.
 * Atribut Fillable membatasi kolom yang boleh diisi melalui pengisian massal Eloquent.
 *
 * @property int $id Identitas unik rekaman.
 * @property int $user_id Identitas pengguna pemilik atau pelaku perubahan.
 * @property string $title Judul proyek riset.
 * @property string $research_question Pertanyaan utama yang menjadi arah riset.
 * @property string $topic Topik utama proyek.
 * @property string|null $description Uraian proyek atau kandidat celah riset sesuai model.
 * @property string|null $objectives Tujuan penelitian yang ingin dicapai.
 * @property string|null $keywords Kata kunci penelusuran literatur.
 * @property string|null $discipline Bidang ilmu penelitian.
 * @property int|null $year_from Batas awal tahun publikasi yang ditelusuri.
 * @property int|null $year_to Batas akhir tahun publikasi yang ditelusuri.
 * @property string $language Bahasa keluaran riset.
 * @property string $research_mode Mode sumber luring atau daring.
 * @property int $target_papers Target jumlah artikel yang dikumpulkan.
 * @property array<string, mixed>|null $settings Pengaturan tambahan proyek dalam bentuk terstruktur.
 * @property string $status Status pemrosesan rekaman.
 * @property Carbon|null $created_at Waktu rekaman dibuat oleh Eloquent.
 * @property Carbon|null $updated_at Waktu perubahan terakhir oleh Eloquent.
 * @property-read User $user Mengambil akun pemilik proyek untuk pembatasan akses.
 * @property-read Collection<int, Paper> $papers Mengambil artikel proyek beserta seleksi, skor relevansi, status analisis, dan waktu relasinya.
 * @property-read Collection<int, Document> $documents Mengambil seluruh PDF privat yang diunggah ke proyek.
 * @property-read Collection<int, ResearchRun> $runs Mengambil riwayat eksekusi alur riset proyek.
 * @property-read Collection<int, PaperAnalysis> $analyses Mengambil hasil analisis artikel dalam konteks proyek.
 * @property-read Collection<int, ResearchGap> $gaps Mengambil kandidat celah riset yang dihasilkan proyek.
 * @property-read Collection<int, ResearchMessage> $messages Mengambil percakapan riset beserta jawaban dan sumbernya.
 * @property-read ChatSession|null $chatSession
 * @property-read Collection<int, ProjectHistory> $history Mengambil catatan audit tindakan pada proyek.
 * @property-read Collection<int, ResearchArtifact> $artifacts Mengambil daftar berkas hasil riset proyek.
 * @property-read Collection<int, Claim> $claims Mengambil klaim yang harus dilengkapi verifikasi bukti.
 * @property-read Collection<int, ProjectPaper> $projectPapers Mengambil rekaman penghubung artikel untuk mengubah seleksi atau metadata khusus proyek.
 */
#[Fillable(['user_id', 'title', 'research_question', 'topic', 'description', 'objectives', 'keywords', 'discipline', 'year_from', 'year_to', 'language', 'research_mode', 'target_papers', 'settings', 'status'])]
class ResearchProject extends Model
{
    /** @use HasFactory<ResearchProjectFactory> */
    use HasFactory;

    // Proyek baru memakai bahasa Indonesia, sumber luring, target 20 artikel, dan status draf.
    protected $attributes = [
        'language' => 'id',
        'research_mode' => 'offline',
        'target_papers' => 20,
        'status' => 'draft',
    ];

    /**
     * Mengubah batas tahun dan target menjadi integer serta pengaturan JSON menjadi array.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year_from' => 'integer',
            'year_to' => 'integer',
            'target_papers' => 'integer',
            'settings' => 'array',
        ];
    }

    /**
     * Mengambil akun pemilik proyek untuk pembatasan akses.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Mengambil artikel proyek beserta seleksi, skor relevansi, status analisis, dan waktu relasinya.
     *
     * @return BelongsToMany<Paper, $this>
     */
    public function papers(): BelongsToMany
    {
        return $this->belongsToMany(Paper::class, 'project_papers', 'project_id', 'paper_id')->withPivot(['id', 'is_selected', 'relevance_score', 'analysis_status'])->withTimestamps();
    }

    /**
     * Mengambil seluruh PDF privat yang diunggah ke proyek.
     *
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'project_id');
    }

    /**
     * Mengambil riwayat eksekusi alur riset proyek.
     *
     * @return HasMany<ResearchRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(ResearchRun::class, 'project_id');
    }

    /**
     * Mengambil hasil analisis artikel dalam konteks proyek.
     *
     * @return HasMany<PaperAnalysis, $this>
     */
    public function analyses(): HasMany
    {
        return $this->hasMany(PaperAnalysis::class, 'project_id');
    }

    /**
     * Mengambil kandidat celah riset yang dihasilkan proyek.
     *
     * @return HasMany<ResearchGap, $this>
     */
    public function gaps(): HasMany
    {
        return $this->hasMany(ResearchGap::class, 'project_id');
    }

    /**
     * Mengambil percakapan riset beserta jawaban dan sumbernya.
     *
     * @return HasMany<ResearchMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ResearchMessage::class, 'project_id');
    }

    /** @return HasOne<ChatSession, $this> */
    public function chatSession(): HasOne
    {
        return $this->hasOne(ChatSession::class, 'project_id');
    }

    /**
     * Mengambil catatan audit tindakan pada proyek.
     *
     * @return HasMany<ProjectHistory, $this>
     */
    public function history(): HasMany
    {
        return $this->hasMany(ProjectHistory::class, 'project_id');
    }

    /**
     * Mengambil daftar berkas hasil riset proyek.
     *
     * @return HasMany<ResearchArtifact, $this>
     */
    public function artifacts(): HasMany
    {
        return $this->hasMany(ResearchArtifact::class, 'project_id');
    }

    /**
     * Mengambil klaim yang harus dilengkapi verifikasi bukti.
     *
     * @return HasMany<Claim, $this>
     */
    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class, 'project_id');
    }

    /**
     * Mengambil rekaman penghubung artikel untuk mengubah seleksi atau metadata khusus proyek.
     *
     * @return HasMany<ProjectPaper, $this>
     */
    public function projectPapers(): HasMany
    {
        return $this->hasMany(ProjectPaper::class, 'project_id');
    }
}
