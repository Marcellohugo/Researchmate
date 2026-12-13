<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Jobs\RunResearchWorkflow;
use App\Models\ResearchProject;
use App\Models\ResearchRun;
use App\Services\Academic\ProjectPaperMetadata;
use App\Services\Documents\AnalysisSourceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class IndependentResearchActions
{
    public const ACTIONS = ['planning', 'analyzing', 'synthesizing', 'identifying_gaps', 'verifying', 'reviewing'];

    public function __construct(private ProjectResearchResults $results, private ProjectPaperMetadata $metadata, private AnalysisSourceService $sources) {}

    /** @param list<int>|null $paperIds */
    public function start(ResearchProject $project, string $action, ?array $paperIds = null): ResearchRun
    {
        if (! in_array($action, self::ACTIONS, true)) {
            throw ValidationException::withMessages(['ai' => 'Aksi AI tidak dikenal.']);
        }

        return DB::transaction(function () use ($project, $action, $paperIds): ResearchRun {
            $project = ResearchProject::query()->lockForUpdate()->findOrFail($project->id);
            if ($project->runs()->blocking()->exists()) {
                throw ValidationException::withMessages(['ai' => 'Tunggu aksi yang berjalan selesai atau hentikan dahulu. Setiap aksi dijalankan sendiri tanpa melanjutkan aksi lain.']);
            }
            $papers = $project->papers()->get();
            $ids = array_values($paperIds ?? ($action === 'analyzing' ? [] : $papers->modelKeys()));
            if (array_diff($ids, $papers->modelKeys()) !== []) {
                throw ValidationException::withMessages(['paper_ids' => 'Artikel harus berasal dari proyek ini.']);
            }
            $input = [];
            if ($action === 'reviewing') {
                $analyses = $this->results->forProject($project)['analysesByPaper']->where('evidence_level', 'full_text')->sortBy('paper_id');
                if ($analyses->isEmpty()) {
                    throw ValidationException::withMessages(['ai' => 'Analisis setidaknya satu artikel dari PDF sebelum membuat tinjauan pustaka.']);
                }
                $ids = $analyses->pluck('paper_id')->all();
                $input = ['analysis_ids' => $analyses->pluck('id')->all(), 'collection_count' => $papers->count()];
            } elseif ($action === 'planning') {
                $ids = [];
            } elseif ($ids === []) {
                throw ValidationException::withMessages(['paper_ids' => 'Pilih setidaknya satu sumber.']);
            }
            if ($project->documents()->whereIn('paper_id', $ids)->whereIn('extraction_status', ['downloading', 'queued', 'processing', 'pending'])->exists()) {
                throw ValidationException::withMessages(['ai' => 'Tunggu pengindeksan PDF sumber selesai terlebih dahulu.']);
            }
            $batch = [];
            if ($action === 'analyzing') {
                if (count($ids) > (int) config('ai.max_papers', 20) || count($ids) !== count(array_unique($ids))) {
                    throw ValidationException::withMessages(['paper_ids' => 'Pilih artikel berbeda sesuai batas jumlah artikel.']);
                }
                $indexed = $project->documents()->whereIn('paper_id', $ids)->where('extraction_status', 'indexed')
                    ->whereHas('chunks')->distinct()->count('paper_id');
                if ($indexed !== count($ids)) {
                    throw ValidationException::withMessages(['ai' => 'Analisis memerlukan isi artikel lengkap dari PDF yang sudah diindeks. Metadata atau abstrak saja tidak digunakan untuk analisis.']);
                }
                if (count($ids) > 1) {
                    $batch['analysis_batch'] = ['id' => (string) Str::uuid(), 'paper_ids' => $ids, 'index' => 0];
                    $ids = [$ids[0]];
                }
            }
            if (in_array($action, ['synthesizing', 'identifying_gaps'], true)) {
                $resultData = $this->results->forProject($project);
                $analyses = [];
                foreach ($papers->whereIn('id', $ids) as $paper) {
                    $paper = $this->metadata->apply($paper, $project);
                    $saved = $resultData['analysesByPaper']->get($paper->id);
                    if ($saved !== null && $saved->evidence_level === 'full_text') {
                        $analyses[] = array_diff_key($saved->structured_analysis, ['invalid_references' => true]);
                    } else {
                        $source = ['paper_id' => $paper->id, 'title' => $paper->title, 'source_kind' => 'raw_source', 'analysis_status' => 'not_analyzed'];
                        $chunks = $this->sources->forPaper($project, $paper);
                        if ($chunks->isEmpty()) {
                            throw ValidationException::withMessages(['ai' => 'Sumber "'.$paper->title.'" belum memiliki isi artikel lengkap yang diindeks. Tambahkan PDF atau batalkan pilihan sumber itu.']);
                        }
                        $source += ['source_access_level' => 'full_text', 'source_chunks' => $chunks->toArray()];
                        $analyses[] = $source;
                    }
                }
                $input = ['analyzing' => ['analyses' => $analyses]];
            }
            if ($action === 'verifying') {
                $synthesisRun = $this->results->forProject($project)['latestActions']->get('synthesizing') ?? $project->runs()->where(function ($query): void {
                    $query->whereNull('workflow_state->execution_mode')->orWhere('workflow_state->execution_mode', '!=', 'independent');
                })->latest('id')->first();
                if ($synthesisRun === null || ! $project->claims()->where('run_id', $synthesisRun->id)->exists()) {
                    throw ValidationException::withMessages(['ai' => 'Belum ada klaim sintesis untuk diperiksa. Verifikasi memeriksa klaim yang sudah tersedia, tanpa menjalankan sintesis otomatis.']);
                }
                $ids = $synthesisRun->workflow_state['paper_ids'] ?? $project->papers()->wherePivot('is_selected', true)->pluck('papers.id')->all();
                $ids = array_values(array_intersect($ids, $papers->modelKeys()));
                $input = ['claim_run_id' => $synthesisRun->id, 'synthesizing' => $synthesisRun->workflow_state['synthesizing'] ?? []];
            }
            if (mb_strlen(json_encode($input, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > 40000) {
                throw ValidationException::withMessages(['ai' => 'Sumber melampaui kapasitas satu permintaan AI. Pilih lebih sedikit artikel atau analisis PDF per artikel dahulu untuk menggunakan ringkasannya.']);
            }

            return self::dispatch($project->id, $batch + [
                'execution_mode' => 'independent', 'action' => $action, 'paper_ids' => array_values($ids), 'input' => $input,
                'project_snapshot' => $project->only(['title', 'topic', 'research_question', 'research_mode', 'language', 'objectives']),
            ]);
        });
    }

    /** Buat satu run per artikel di dalam transaksi yang masih mengunci proyek. */
    public static function advanceAnalysisBatch(ResearchRun $run): void
    {
        $state = $run->workflow_state;
        $batch = $state['analysis_batch'] ?? null;
        if (! $batch || ($state['action'] ?? null) !== 'analyzing' || ! in_array($run->status, ['completed', 'failed'], true)) {
            return;
        }
        $batch['index']++;
        $nextId = $batch['paper_ids'][$batch['index']] ?? null;
        if ($nextId !== null) {
            self::dispatch($run->project_id, [
                'execution_mode' => 'independent', 'action' => 'analyzing', 'paper_ids' => [$nextId],
                'input' => [], 'project_snapshot' => $state['project_snapshot'], 'analysis_batch' => $batch,
            ]);
        }
    }

    /** @param array<string, mixed> $state */
    private static function dispatch(int $projectId, array $state): ResearchRun
    {
        $run = ResearchRun::query()->create([
            'project_id' => $projectId, 'status' => 'pending', 'current_stage' => $state['action'], 'workflow_state' => $state,
        ]);
        RunResearchWorkflow::dispatch($run->id)->afterCommit();

        return $run;
    }

    /** Lanjutkan antrean tepat satu kali meskipun worker melaporkan kegagalan yang sama lagi. */
    public static function fail(ResearchRun $run, ?\Throwable $exception): void
    {
        DB::transaction(function () use ($run, $exception): void {
            ResearchProject::query()->whereKey($run->project_id)->lockForUpdate()->first();
            $locked = ResearchRun::query()->whereKey($run->id)->lockForUpdate()->first();
            if (! $locked || ($locked->workflow_state['execution_mode'] ?? null) !== 'independent'
                || in_array($locked->status, ['completed', 'failed', 'cancelled'], true)) {
                return;
            }
            $state = $locked->workflow_state ?? [];
            $state['error'] = mb_substr($exception?->getMessage() ?? 'Aksi AI terhenti. Silakan coba kembali.', 0, 2000);
            $locked->update(['status' => 'failed', 'finished_at' => now(), 'workflow_state' => $state]);
            self::advanceAnalysisBatch($locked);
        });
    }
}
