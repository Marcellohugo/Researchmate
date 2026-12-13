<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Jobs\RunResearchWorkflow;
use App\Models\AgentStep;
use App\Models\Claim;
use App\Models\PaperAnalysis;
use App\Models\ResearchGap;
use App\Models\ResearchProject;
use App\Models\ResearchRun;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Menjalankan satu tahap alur riset, menyimpan hasil dan status, serta menjadwalkan tahap lanjutan secara aman. */
class AgentOrchestrator
{
    /** Menyediakan pemilih agen dan validator bukti yang digunakan saat hasil tahap disimpan. */
    public function __construct(private AgentRegistry $agents, private ToolRegistry $tools) {}

    /** Mengunci run, menjalankan atau memakai ulang tahap, mengelola revisi/kegagalan, dan melepas kunci sebelum melanjutkan. */
    public function run(ResearchRun $run): void
    {
        if (($run->workflow_state['execution_mode'] ?? null) === 'independent') {
            $this->runIndependent($run);

            return;
        }
        // PostgreSQL memakai advisory lock pada koneksi; backend lain memakai cache lock agar satu run tidak diproses bersamaan.
        $postgres = DB::getDriverName() === 'pgsql';
        $lock = Cache::lock('research-run:'.$run->id, 1860);
        $acquired = $postgres ? (bool) DB::selectOne('SELECT pg_try_advisory_lock(?) AS acquired', [-$run->id])?->acquired : $lock->get();
        if (! $acquired) {
            return;
        }
        $next = false;
        try {
            // Baca status terbaru sebelum bekerja; checkpoint pengguna, run selesai, dan pembatalan harus menghentikan inferensi.
            $run->refresh();
            if (in_array($run->status, ['awaiting_paper_selection', 'awaiting_approval', 'completed', 'cancelled'], true)) {
                return;
            }
            if ($run->status === 'failed' && $run->retry_count > (int) config('ai.max_retries', 2)) {
                return;
            }
            // Validasi tahap terhadap daftar yang didukung sebelum memilih agen dan checkpoint revisi.
            $stage = $run->current_stage ?: 'planning';
            if (! in_array($stage, WorkflowStateManager::STAGES, true)) {
                throw new \RuntimeException('Status alur tersimpan tidak valid.');
            }
            $project = $run->project;
            $agent = $this->agents->get($stage);
            $state = $run->workflow_state ?? [];
            $revision = (int) ($state['revision_count'] ?? 0);
            $stepName = $stage.':'.$revision;
            if (ResearchRun::query()->whereKey($run->id)->whereNotIn('status', ['awaiting_paper_selection', 'awaiting_approval', 'completed', 'cancelled'])
                ->update(['status' => $stage, 'started_at' => $run->started_at ?? now()]) !== 1) {
                return;
            }
            // Identitas tahap dan nomor revisi memungkinkan hasil selesai dipakai ulang setelah worker terhenti.
            $step = AgentStep::query()->firstOrCreate(['run_id' => $run->id, 'step_name' => $stepName], ['agent_name' => $agent->name(), 'status' => 'pending']);
            $started = microtime(true);
            // Kirim hanya keluaran tahap yang diperlukan agar konteks tidak membesar dan data tahap lain tidak tercampur.
            $input = match ($stage) {
                'planning', 'discovering' => ['research_plan' => $run->research_plan ?? []],
                'analyzing' => [],
                'synthesizing' => array_intersect_key($state, array_flip(['analyzing', 'revision_feedback'])),
                'identifying_gaps' => array_intersect_key($state, array_flip(['analyzing', 'synthesizing', 'revision_feedback'])),
                'verifying' => array_intersect_key($state, array_flip(['analyzing', 'synthesizing', 'identifying_gaps'])),
            };
            // Jangan kirim isi referensi yang ditolak kembali sebagai sumber model; simpan hanya jumlah penolakannya.
            if (isset($input['analyzing']['analyses'])) {
                $input['analyzing']['analyses'] = array_map(
                    fn (array $analysis): array => array_diff_key($analysis, ['invalid_references' => true]) + ['invalid_reference_count' => count($analysis['invalid_references'] ?? [])],
                    $input['analyzing']['analyses'],
                );
            }
            $context = new AgentContext($project, $run, $input);
            try {
                // Checkpoint completed dipakai ulang tanpa inferensi baru agar retry tidak menggandakan pekerjaan.
                if ($step->status === 'completed') {
                    $output = $step->output_payload ?? [];
                } else {
                    $step->update(['status' => 'running', 'input_payload' => $input, 'started_at' => now(), 'completed_at' => null, 'duration_ms' => null, 'error_message' => null]);
                    $output = $agent->execute($context)->output;
                }
                // Simpan hasil, checkpoint, dan status berikutnya secara atomik dengan urutan lock proyek lalu run.
                $next = DB::transaction(function () use ($run, $step, $stage, $output, $context, $started): bool {
                    ResearchProject::query()->whereKey($context->project->id)->lockForUpdate()->firstOrFail();
                    $locked = ResearchRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
                    $run->setRawAttributes($locked->getAttributes(), true);
                    if ($run->status === 'cancelled') {
                        $step->update(['status' => 'cancelled', 'completed_at' => now()]);

                        return false;
                    }
                    $this->persist($stage, $output, $context);
                    $state = $run->workflow_state ?? [];
                    $state[$stage] = $output;
                    $status = match ($stage) {
                        'planning' => 'discovering', 'discovering' => 'awaiting_paper_selection',
                        'analyzing' => 'synthesizing', 'synthesizing' => 'identifying_gaps', 'identifying_gaps' => 'verifying',
                        'verifying' => 'awaiting_approval',
                    };
                    // Verifikasi boleh meminta ulang sintesis, dengan batas revisi otomatis paling banyak dua putaran.
                    if ($stage === 'verifying' && ($output['revision_requested'] ?? false)) {
                        $revision = (int) ($state['revision_count'] ?? 0);
                        if ($revision < min(2, (int) config('ai.max_retries', 2))) {
                            $state['revision_count'] = $revision + 1;
                            $state['revision_feedback'] = $output['feedback'] ?? 'Lengkapi atau hapus klaim tanpa bukti.';
                            $status = 'synthesizing';
                        } else {
                            $state['revision_limit_reached'] = true;
                        }
                    }
                    $step->update(['status' => 'completed', 'output_payload' => $output, 'completed_at' => now(), 'duration_ms' => (int) ((microtime(true) - $started) * 1000)]);
                    $run->update(['status' => $status, 'current_stage' => $status, 'workflow_state' => $state, 'retry_count' => 0] + ($stage === 'planning' ? ['research_plan' => $output] : []));

                    return in_array($status, WorkflowStateManager::STAGES, true);
                });
            } catch (AnalysisPendingException) {
                // Analisis bertahap yang menyerahkan batch berikutnya bukan kegagalan; kembalikan langkah ke pending.
                $next = DB::transaction(function () use ($run, $step): bool {
                    ResearchProject::query()->whereKey($run->project_id)->lockForUpdate()->firstOrFail();
                    $locked = ResearchRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
                    $run->setRawAttributes($locked->getAttributes(), true);
                    if ($run->status === 'cancelled') {
                        $step->update(['status' => 'cancelled', 'completed_at' => now()]);

                        return false;
                    }
                    $step->update(['status' => 'pending', 'error_message' => null]);
                    $run->update(['status' => 'analyzing', 'current_stage' => 'analyzing', 'retry_count' => 0]);

                    return true;
                });
            } catch (\Throwable $exception) {
                // Rekam error terbatas, durasi, dan maksimal 30 riwayat kegagalan tanpa menimpa pembatalan.
                DB::transaction(function () use ($run, $step, $stage, $started, $exception): void {
                    ResearchProject::query()->whereKey($run->project_id)->lockForUpdate()->firstOrFail();
                    $locked = ResearchRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
                    $run->setRawAttributes($locked->getAttributes(), true);
                    if ($run->status !== 'cancelled') {
                        $state = $run->workflow_state ?? [];
                        $state['error'] = mb_substr($exception->getMessage(), 0, 2000);
                        $failures = $state['failures'] ?? [];
                        $failures[] = ['stage' => $stage, 'error' => $state['error'], 'at' => now()->toIso8601String(), 'attempt' => $run->retry_count + 1];
                        $state['failures'] = array_slice($failures, -30);
                        $run->update(['status' => 'failed', 'retry_count' => $run->retry_count + 1, 'workflow_state' => $state]);
                        $step->update(['status' => 'failed', 'error_message' => mb_substr($exception->getMessage(), 0, 2000), 'completed_at' => now(), 'duration_ms' => (int) ((microtime(true) - $started) * 1000)]);
                    } else {
                        $step->update(['status' => 'cancelled', 'completed_at' => now()]);
                    }
                });
                throw $exception;
            }
        } finally {
            // Lepaskan lock meskipun agen gagal atau keluar lebih awal supaya worker berikutnya tidak tertahan.
            if ($postgres) {
                DB::selectOne('SELECT pg_advisory_unlock(?)', [-$run->id]);
            } else {
                $lock->release();
            }
        }
        // Antrekan giliran berikutnya setelah lock dilepas; checkpoint pengguna tidak dijalankan otomatis.
        if ($next) {
            RunResearchWorkflow::dispatch($run->id);
        }
    }

    private function runIndependent(ResearchRun $run): void
    {
        $postgres = DB::getDriverName() === 'pgsql';
        $lock = Cache::lock('research-run:'.$run->id, 1860);
        $acquired = $postgres ? (bool) DB::selectOne('SELECT pg_try_advisory_lock(?) AS acquired', [-$run->id])?->acquired : $lock->get();
        if (! $acquired) {
            return;
        }
        $continue = false;
        try {
            $run->refresh();
            if (in_array($run->status, ['completed', 'failed', 'cancelled'], true)) {
                return;
            }
            $state = $run->workflow_state ?? [];
            $action = $state['action'] ?? '';
            if (! in_array($action, IndependentResearchActions::ACTIONS, true)) {
                throw new \RuntimeException('Aksi AI tersimpan tidak valid.');
            }
            $context = new AgentContext($run->project, $run, $state['input'] ?? []);
            $step = $run->steps()->firstOrCreate(['step_name' => 'independent:'.$action], ['agent_name' => $this->agents->get($action)->name(), 'status' => 'pending']);
            if (ResearchRun::query()->whereKey($run->id)->whereIn('status', ['pending', $action])
                ->update(['status' => $action, 'started_at' => $run->started_at ?? now()]) !== 1) {
                $step->update(['status' => 'cancelled', 'completed_at' => now()]);

                return;
            }
            $step->update(['status' => 'running', 'started_at' => now()]);
            $started = microtime(true);
            try {
                $output = $this->agents->get($action)->execute($context)->output;
                DB::transaction(function () use ($run, $context, $action, $step, $output, $started): void {
                    ResearchProject::query()->whereKey($run->project_id)->lockForUpdate()->firstOrFail();
                    $locked = ResearchRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
                    if (in_array($locked->status, ['completed', 'failed', 'cancelled'], true)) {
                        $step->update(['status' => 'cancelled', 'completed_at' => now()]);

                        return;
                    }
                    $this->persist($action, $output, $context);
                    $state = $locked->workflow_state ?? [];
                    $state[$action] = $output;
                    $locked->update(['status' => 'completed', 'finished_at' => now(), 'workflow_state' => $state] + ($action === 'planning' ? ['research_plan' => $output] : []));
                    $step->update(['status' => 'completed', 'output_payload' => $output, 'completed_at' => now(), 'duration_ms' => (int) ((microtime(true) - $started) * 1000)]);
                    IndependentResearchActions::advanceAnalysisBatch($locked);
                });
            } catch (AnalysisPendingException) {
                $continue = DB::transaction(function () use ($run, $step): bool {
                    ResearchProject::query()->whereKey($run->project_id)->lockForUpdate()->firstOrFail();
                    $locked = ResearchRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
                    if ($locked->status === 'cancelled') {
                        $step->update(['status' => 'cancelled', 'completed_at' => now()]);

                        return false;
                    }
                    $step->update(['status' => 'pending']);

                    return true;
                });
            } catch (\Throwable $exception) {
                IndependentResearchActions::fail($run, $exception);
                $step->update(['status' => $run->fresh()?->status === 'cancelled' ? 'cancelled' : 'failed', 'error_message' => mb_substr($exception->getMessage(), 0, 2000), 'completed_at' => now()]);
            }
        } catch (\Throwable $exception) {
            IndependentResearchActions::fail($run, $exception);
        } finally {
            if ($postgres) {
                DB::selectOne('SELECT pg_advisory_unlock(?)', [-$run->id]);
            } else {
                $lock->release();
            }
        }
        // Hanya lanjutkan batch artikel yang sama; tidak pernah menjadwalkan agen lain.
        if ($continue) {
            RunResearchWorkflow::dispatch($run->id);
        }
    }

    /**
     * Memetakan keluaran tiap tahap ke analisis, klaim beserta bukti, celah riset, dan status metadata proyek.
     *
     * @param  array<string, mixed>  $output
     */
    private function persist(string $stage, array $output, AgentContext $context): void
    {
        $project = $context->project;
        // Simpan analisis berdasarkan proyek, artikel, dan run; status pivot mencerminkan hasil eksekusi aktif.
        if ($stage === 'analyzing') {
            foreach ($output['analyses'] as $analysis) {
                PaperAnalysis::query()->updateOrCreate(['project_id' => $project->id, 'paper_id' => $analysis['paper_id'], 'run_id' => $context->run->id], ['structured_analysis' => $analysis, 'evidence_level' => $analysis['source_access_level'], 'analysis_model' => config('ai.chat_model')]);
                $project->papers()->updateExistingPivot($analysis['paper_id'], ['analysis_status' => $analysis['analysis_status']]);
            }
        }
        // Bangun ulang klaim run ini dan hanya simpan referensi yang lolos kecocokan sumber.
        if ($stage === 'synthesizing') {
            Claim::query()->where('run_id', $context->run->id)->delete();
            foreach ($output['claims'] as $item) {
                $evidence = $this->tools->verifyEvidence($context, $item['evidence_references']);
                $claim = Claim::query()->create(['project_id' => $project->id, 'run_id' => $context->run->id, 'claim_text' => $item['claim_text'], 'verification_status' => $evidence['valid'] === [] ? 'unsupported' : ($evidence['invalid'] !== [] ? 'insufficient_evidence' : 'needs_human_review')]);
                foreach ($evidence['valid'] as $reference) {
                    $claim->evidence()->create(['paper_id' => $reference['paper_id'], 'document_id' => $reference['document_id'], 'chunk_id' => $reference['chunk_id'], 'evidence_text' => $reference['quote'], 'support_type' => $reference['chunk_id'] === null ? 'abstract' : 'document']);
                }
            }
        }
        // Bukti pendukung harus sekaligus berada dalam koleksi proyek dan dirujuk oleh kutipan yang valid.
        if ($stage === 'identifying_gaps') {
            ResearchGap::query()->where('run_id', $context->run->id)->delete();
            foreach ($output['gaps'] as $item) {
                $evidence = $this->tools->verifyEvidence($context, $item['evidence_references']);
                $ownedIds = $project->papers()->whereIn('papers.id', $item['supporting_paper_ids'])->pluck('papers.id')->all();
                $referencedIds = array_values(array_unique(array_column($evidence['valid'], 'paper_id')));
                $supportedIds = array_values(array_intersect($ownedIds, $referencedIds));
                $missingSupport = count($supportedIds) !== count(array_unique($item['supporting_paper_ids'])) || array_diff($referencedIds, $ownedIds) !== [];
                ResearchGap::query()->create([
                    'project_id' => $project->id, 'run_id' => $context->run->id, 'title' => $item['gap_title'], 'category' => $item['gap_category'], 'description' => $item['gap_description'],
                    'rationale' => $item['rationale'], 'proposed_question' => $item['proposed_research_question'], 'suggested_methodology' => $item['suggested_methodology'],
                    'supporting_evidence' => ['references' => $evidence['valid'], 'invalid_references' => $evidence['invalid'], 'paper_ids' => $supportedIds, 'limitations' => $item['limitations']],
                    'review_status' => $evidence['valid'] === [] || $evidence['invalid'] !== [] || $missingSupport ? 'insufficient_evidence' : 'needs_human_review',
                ]);
            }
        }
        // Terapkan hasil pemeriksaan pada klaim run ini dan metadata pivot proyek, bukan metadata artikel global.
        if ($stage === 'verifying') {
            foreach ($output['checks'] as $check) {
                Claim::query()->where('project_id', $project->id)->where('run_id', $context->input['claim_run_id'] ?? $context->run->id)->whereKey($check['claim_id'])->update(['verification_status' => $check['status']]);
            }
            foreach ($output['metadata_checks'] as $check) {
                $projectPaper = $project->projectPapers()->where('paper_id', $check['paper_id'])->lockForUpdate()->first();
                if ($projectPaper !== null) {
                    $metadata = $projectPaper->metadata_overrides ?? [];
                    $metadata['metadata_verification_status'] = $check['status'];
                    $projectPaper->update(['metadata_overrides' => $metadata]);
                }
            }
        }
    }
}
