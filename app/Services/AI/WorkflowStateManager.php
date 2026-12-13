<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\ResearchProject;
use App\Models\ResearchRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Mengelola transisi alur yang dipicu pengguna dengan transaksi, penguncian, dan validasi checkpoint. */
class WorkflowStateManager
{
    // Urutan tahap yang dapat dieksekusi agen; status checkpoint pengguna berada di luar daftar ini.
    public const STAGES = ['planning', 'discovering', 'analyzing', 'synthesizing', 'identifying_gaps', 'verifying'];

    /** Memulai run baru hanya ketika tidak ada alur aktif atau pengindeksan dokumen yang masih berlangsung. */
    public function start(ResearchProject $project): ResearchRun
    {
        return DB::transaction(function () use ($project): ResearchRun {
            $locked = ResearchProject::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $existing = ResearchRun::query()->where('project_id', $project->id)->blocking()->latest('id')->first();
            if ($existing !== null) {
                throw ValidationException::withMessages(['workflow' => 'Alur proyek ini belum selesai. Gunakan tombol lanjutkan atau batalkan alur terlebih dahulu.']);
            }
            if ($locked->documents()->whereIn('extraction_status', ['downloading', 'queued', 'processing', 'pending'])->exists()) {
                throw ValidationException::withMessages(['workflow' => 'Tunggu pengindeksan PDF selesai sebelum memulai alur riset.']);
            }
            $project->update(['status' => 'in_progress']);

            return ResearchRun::query()->create(['project_id' => $project->id, 'status' => 'pending', 'current_stage' => 'planning', 'workflow_state' => [
                'tool_call_count' => 0, 'revision_count' => 0,
                // Simpan judul, pertanyaan, dan mode saat run dimulai agar laporan historis tidak berubah mengikuti pengaturan proyek.
                'project_snapshot' => $locked->only(['title', 'research_question', 'research_mode']),
            ], 'retry_count' => 0]);
        });
    }

    /** Mengambil run terbaru yang boleh dilanjutkan dan mereset penghitung percobaan setelah kegagalan. */
    public function resume(ResearchProject $project): ResearchRun
    {
        return DB::transaction(function () use ($project): ResearchRun {
            ResearchProject::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $run = ResearchRun::query()->where('project_id', $project->id)->latest('id')->lockForUpdate()->firstOrFail();
            $this->requireLegacyRun($run);
            if (in_array($run->status, ['completed', 'cancelled', 'awaiting_paper_selection', 'awaiting_approval'], true)) {
                throw ValidationException::withMessages(['workflow' => 'Tahap ini memerlukan tindakan pada checkpoint atau sudah selesai.']);
            }
            if ($run->status === 'failed') {
                $run->update(['status' => $run->current_stage, 'retry_count' => 0]);
            }

            return $run;
        });
    }

    /**
     * Memvalidasi artikel pilihan milik proyek lalu membuka tahap analisis setelah checkpoint penelusuran.
     *
     * @param  list<int>  $paperIds
     */
    public function select(ResearchProject $project, array $paperIds): ResearchRun
    {
        return DB::transaction(function () use ($project, $paperIds): ResearchRun {
            ResearchProject::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $run = ResearchRun::query()->where('project_id', $project->id)->latest('id')->lockForUpdate()->firstOrFail();
            $this->requireLegacyRun($run);
            if ($run->status !== 'awaiting_paper_selection') {
                throw ValidationException::withMessages(['workflow' => 'Pemilihan artikel hanya tersedia setelah penelusuran selesai.']);
            }
            // Hilangkan ID duplikat, pastikan seluruhnya milik proyek, lalu batasi sesuai target dan konfigurasi maksimum.
            $paperIds = array_values(array_unique($paperIds));
            $owned = $project->papers()->whereIn('papers.id', $paperIds)->pluck('papers.id')->all();
            if ($paperIds === [] || count($paperIds) > min($project->target_papers, (int) config('ai.max_papers', 20)) || count($owned) !== count($paperIds)) {
                throw ValidationException::withMessages(['paper_ids' => 'Pilih artikel dari proyek ini sesuai batas jumlah artikel.']);
            }
            // Reset pilihan lama hanya pada proyek ini sebelum menandai artikel yang baru dipilih.
            $project->papers()->newPivotStatement()->where('project_id', $project->id)->update(['is_selected' => false]);
            foreach ($paperIds as $id) {
                $project->papers()->updateExistingPivot($id, ['is_selected' => true, 'analysis_status' => 'pending']);
            }
            $state = $run->workflow_state ?? [];
            $state['selected_paper_ids'] = $paperIds;
            $state['paper_selection_at'] = now()->toIso8601String();
            $run->update(['status' => 'analyzing', 'current_stage' => 'analyzing', 'workflow_state' => $state]);

            return $run;
        });
    }

    /** Mencatat pemilik proyek dan waktu persetujuan lalu menandai run serta proyek selesai. */
    public function approve(ResearchProject $project): ResearchRun
    {
        return DB::transaction(function () use ($project): ResearchRun {
            ResearchProject::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $run = ResearchRun::query()->where('project_id', $project->id)->latest('id')->lockForUpdate()->firstOrFail();
            $this->requireLegacyRun($run);
            if ($run->status !== 'awaiting_approval') {
                throw ValidationException::withMessages(['workflow' => 'Hasil belum berada pada tahap persetujuan.']);
            }
            $state = $run->workflow_state ?? [];
            // Simpan jejak persetujuan pemilik dan waktu sebagai checkpoint manusia sebelum run dinyatakan completed.
            $state['approved_by'] = $project->user_id;
            $state['approved_at'] = now()->toIso8601String();
            $run->update(['status' => 'completed', 'finished_at' => now(), 'workflow_state' => $state]);
            $project->update(['status' => 'completed']);

            return $run;
        });
    }

    /** Membatalkan run terbaru yang masih aktif dan mengembalikan proyek ke status draf. */
    public function cancel(ResearchProject $project): void
    {
        DB::transaction(function () use ($project): void {
            ResearchProject::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $run = ResearchRun::query()->where('project_id', $project->id)->blocking()->latest('id')->lockForUpdate()->first()
                ?? ResearchRun::query()->where('project_id', $project->id)->latest('id')->lockForUpdate()->firstOrFail();
            if (in_array($run->status, ['completed', 'cancelled'], true)) {
                throw ValidationException::withMessages(['workflow' => 'Alur ini sudah selesai.']);
            }
            $run->update(['status' => 'cancelled', 'finished_at' => now()]);
            $project->update(['status' => 'draft']);
        });
    }

    private function requireLegacyRun(ResearchRun $run): void
    {
        if (($run->workflow_state['execution_mode'] ?? null) === 'independent') {
            throw ValidationException::withMessages(['workflow' => 'Tindakan AI ini berjalan mandiri. Jalankan kembali fitur yang diperlukan dari proyek.']);
        }
    }
}
