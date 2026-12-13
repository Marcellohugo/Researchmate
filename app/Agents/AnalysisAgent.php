<?php

declare(strict_types=1);

namespace App\Agents;

use App\Models\AgentStep;
use App\Models\Paper;
use App\Models\PaperAnalysis;
use App\Models\PaperChunk;
use App\Models\ResearchProject;
use App\Models\ResearchRun;
use App\Services\Academic\ProjectPaperMetadata;
use App\Services\AI\AbstractAgent;
use App\Services\AI\AgentContext;
use App\Services\AI\AgentResult;
use App\Services\AI\AnalysisPendingException;
use App\Services\Documents\AnalysisSourceService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menganalisis seluruh sumber artikel terpilih melalui batch dan agregasi yang dapat dilanjutkan dari checkpoint.
 *
 * @phpstan-type AnalysisSource array{paper: Paper, chunks: Collection<int, PaperChunk>, metadata: array<string, mixed>, signature: string, batches: list<Collection<int, PaperChunk>>}
 */
class AnalysisAgent extends AbstractAgent
{
    /** Menentukan nama prompt dan identitas catatan untuk agen analisis. */
    public function name(): string
    {
        return 'analysis';
    }

    /** Membatasi alat agen pada retrieval potongan dan penyimpanan analisis artikel. */
    public function permissions(): array
    {
        return ['retrieve_document_chunks', 'save_paper_analysis'];
    }

    /** Mendefinisikan keluaran analisis dengan bidang yang boleh kosong dan kutipan pendek agar batch tetap terkendali. */
    protected function schema(): array
    {
        $nullable = ['type' => ['string', 'null'], 'maxLength' => 1000];
        $evidence = $this->evidenceSchema();
        $evidence['items']['properties']['quote']['maxLength'] = 400;
        $gapEvidence = $evidence;
        $gapEvidence['maxItems'] = 3;

        return $this->objectSchema([
            'title' => ['type' => 'string', 'maxLength' => 1000], 'research_objective' => $nullable, 'methodology' => $nullable,
            'research_design' => $nullable, 'sample' => $nullable, 'variables' => $nullable,
            'main_findings' => $nullable, 'limitations' => $nullable, 'recommendations' => $nullable,
            'article_synthesis' => ['type' => ['string', 'null'], 'maxLength' => 1500],
            'research_gaps' => ['type' => 'array', 'maxItems' => 3, 'items' => $this->objectSchema([
                'title' => ['type' => 'string', 'maxLength' => 200],
                'description' => ['type' => 'string', 'maxLength' => 1000],
                'proposed_question' => $nullable, 'suggested_methodology' => $nullable,
                'evidence_references' => $gapEvidence,
            ])],
            'evidence_references' => $evidence,
            'source_access_level' => ['type' => 'string', 'enum' => ['full_text']],
            'analysis_status' => ['type' => 'string', 'enum' => ['supported', 'insufficient_evidence', 'not_reported']],
        ]);
    }

    /** Memakai ulang hasil tersimpan, mengekstrak tiap batch, lalu mengagregasi bagian hingga menjadi analisis artikel. */
    public function execute(AgentContext $context): AgentResult
    {
        $analyses = [];
        $generated = false;
        // Analisis hanya mencakup artikel yang telah dipilih pengguna pada pivot proyek.
        $papers = $context->project->papers();
        $independent = ($context->run->workflow_state['execution_mode'] ?? null) === 'independent';
        if ($independent) {
            $papers->whereIn('papers.id', $context->run->workflow_state['paper_ids'] ?? []);
        } else {
            $papers->wherePivot('is_selected', true);
        }
        $papers = $papers->get();
        if ($papers->isEmpty()) {
            throw new \RuntimeException('Pilih setidaknya satu artikel sebelum analisis.');
        }
        $prepared = [];
        if ($independent) {
            foreach ($papers as $paper) {
                $prepared[$paper->id] = $this->prepareSource($context, $paper);
            }
            $this->initializeProgress($context, $prepared);
        }
        foreach ($papers as $paper) {
            $context->run->refresh();
            if ($context->run->status === 'cancelled') {
                break;
            }
            $stepName = 'analysis:paper:'.$paper->id;
            // Hasil artikel yang sudah completed pada run ini dapat digunakan kembali tanpa membaca ulang model.
            $savedStep = AgentStep::query()->where('run_id', $context->run->id)->where('step_name', $stepName)->where('status', 'completed')->first();
            if ($savedStep !== null && $this->reusablePaper($savedStep, $prepared[$paper->id]['signature'] ?? null)) {
                $analyses[] = $savedStep->output_payload;

                continue;
            }
            $preparedSource = $prepared[$paper->id] ?? $this->prepareSource($context, $paper);
            ['paper' => $paper, 'chunks' => $chunks, 'metadata' => $metadata, 'signature' => $signature, 'batches' => $batches] = $preparedSource;
            $source = 'full_text';
            $input = ['paper' => $paper->only(['id', 'title', 'authors', 'publication_year']), 'source_access_level' => $source, 'source_signature' => $signature];
            $parts = [];
            // Ekstrak semua batch sesuai urutan sumber, sambil menyimpan hasil tiap batch sebagai checkpoint.
            foreach ($batches as $index => $batch) {
                $part = $this->checkpoint($context, $paper->id, $stepName.':batch:'.$index.':'.$signature,
                    $input + ['mode' => 'extract', 'batch_number' => $index + 1, 'batch_count' => count($batches), 'chunks' => $batch->values()->toArray()],
                    array_values(array_map(fn ($chunk): int => $chunk->id, $batch->all())), $generated);
                if ($part === null) {
                    return new AgentResult(['analyses' => $analyses]);
                }
                $parts[] = $part;
            }
            $level = 0;
            // Gabungkan ringkasan secara hierarkis dalam kelompok tiga agar konteks model tetap terbatas.
            while (count($parts) > 1) {
                $merged = [];
                foreach (array_chunk($parts, 3) as $index => $group) {
                    if (count($group) === 1) {
                        $merged[] = $group[0];

                        continue;
                    }
                    $part = $this->checkpoint($context, $paper->id, $stepName.':merge:'.$level.':'.$index.':'.$signature,
                        $input + ['mode' => 'aggregate', 'parts' => array_map(fn (array $part): array => array_diff_key($part, ['invalid_references' => true]), $group)],
                        null, $generated, $group);
                    if ($part === null) {
                        return new AgentResult(['analyses' => $analyses]);
                    }
                    $merged[] = $part;
                }
                $parts = $merged;
                $level++;
            }
            $analysis = $parts[0];
            $analysis['source_access_level'] = $source;
            // Simpan cakupan potongan PDF yang benar-benar diberikan kepada model.
            $analysis['coverage_strategy'] = 'full_text_batches';
            $analysis['source_chunk_count'] = $chunks->count();
            $analysis['analyzed_chunk_count'] = $chunks->count();
            $analysis['analysis_batch_count'] = count($batches);
            $analysis['aggregation_passes'] = $level;
            $analysis['title'] = $paper->title;
            $analysis['paper_metadata'] = $metadata;
            $analysis['paper_id'] = $paper->id;
            // Sebelum menyimpan hasil artikel, periksa pembatalan lagi di bawah lock proyek dan run.
            $saved = DB::transaction(function () use ($context, $paper, $analysis, $stepName, $signature): bool {
                ResearchProject::query()->whereKey($context->project->id)->lockForUpdate()->firstOrFail();
                $run = ResearchRun::query()->whereKey($context->run->id)->lockForUpdate()->firstOrFail();
                if ($run->status === 'cancelled') {
                    return false;
                }
                PaperAnalysis::query()->updateOrCreate(['project_id' => $context->project->id, 'paper_id' => $paper->id, 'run_id' => $context->run->id], ['structured_analysis' => $analysis, 'evidence_level' => $analysis['source_access_level'], 'analysis_model' => config('ai.chat_model')]);
                AgentStep::query()->updateOrCreate(['run_id' => $context->run->id, 'step_name' => $stepName], ['agent_name' => $this->name(), 'status' => 'completed', 'input_payload' => ['source_signature' => $signature], 'output_payload' => $analysis, 'completed_at' => now()]);

                return true;
            });
            if (! $saved) {
                break;
            }
            $analyses[] = $analysis;
        }

        return new AgentResult(['analyses' => $analyses]);
    }

    /** @return AnalysisSource */
    private function prepareSource(AgentContext $context, Paper $paper): array
    {
        $paper = app(ProjectPaperMetadata::class)->apply($paper, $context->project);
        $sources = app(AnalysisSourceService::class);
        $chunks = $sources->forPaper($context->project, $paper);
        if ($chunks->isEmpty()) {
            throw new \RuntimeException('Analisis memerlukan isi artikel lengkap dari PDF yang sudah diindeks. Metadata atau abstrak saja tidak digunakan untuk analisis.');
        }
        $metadata = $paper->only(['title', 'authors', 'publication_year', 'doi', 'journal_name', 'source_url', 'volume', 'issue', 'pages', 'metadata_source', 'metadata_verification_status']);
        // Checkpoint hanya memakai metadata dan isi PDF, sehingga abstrak penyedia tidak menjadi sumber analisis.
        $signature = hash('sha256', json_encode(['article_results_v1', $metadata, $chunks->toArray()], JSON_THROW_ON_ERROR));
        $batches = $sources->batches($chunks);

        return compact('paper', 'chunks', 'metadata', 'signature', 'batches');
    }

    private function reusablePaper(?AgentStep $step, ?string $signature): bool
    {
        return $step !== null && ($step->output_payload['source_access_level'] ?? null) === 'full_text'
            && array_key_exists('article_synthesis', $step->output_payload) && array_key_exists('research_gaps', $step->output_payload)
            && ($signature === null || ! isset($step->input_payload['source_signature']) || $step->input_payload['source_signature'] === $signature);
    }

    /** @param array<int, AnalysisSource> $prepared */
    private function initializeProgress(AgentContext $context, array $prepared): void
    {
        $steps = $context->run->steps()->where('status', 'completed')->pluck('step_name')->all();
        $completed = 0;
        // Satu unit terakhir menunggu penyimpanan hasil dan status completed oleh orchestrator.
        $total = 1;
        foreach ($prepared as $paperId => $source) {
            $prefix = 'analysis:paper:'.$paperId;
            $required = [];
            foreach ($source['batches'] as $index => $batch) {
                $required[] = $prefix.':batch:'.$index.':'.$source['signature'];
            }
            $parts = count($source['batches']);
            for ($level = 0; $parts > 1; $level++) {
                for ($index = 0; $index * 3 + 1 < $parts; $index++) {
                    $required[] = $prefix.':merge:'.$level.':'.$index.':'.$source['signature'];
                }
                $parts = (int) ceil($parts / 3);
            }
            $total += count($required);
            $paperStep = in_array($prefix, $steps, true) ? $context->run->steps()->where('step_name', $prefix)->first() : null;
            $completed += $this->reusablePaper($paperStep, $source['signature'])
                ? count($required) : count(array_intersect($required, $steps));
        }
        DB::transaction(function () use ($context, $completed, $total): void {
            ResearchProject::query()->whereKey($context->project->id)->lockForUpdate()->firstOrFail();
            $run = ResearchRun::query()->whereKey($context->run->id)->lockForUpdate()->firstOrFail();
            if (in_array($run->status, ['cancelled', 'completed'], true)) {
                return;
            }
            $state = $run->workflow_state ?? [];
            $state['analysis_progress'] = compact('completed', 'total');
            $run->update(['workflow_state' => $state]);
        });
    }

    /**
     * Menghasilkan maksimal satu hasil AI baru per job serta memvalidasi ruang lingkup dan isi bukti sebelum menyimpan checkpoint.
     *
     * @param  array<string, mixed>  $input
     * @param  list<int>|null  $chunkIds
     * @param  list<array<string, mixed>>  $parts
     * @return array<string, mixed>|null
     */
    private function checkpoint(AgentContext $context, int $paperId, string $stepName, array $input, ?array $chunkIds, bool &$generated, array $parts = []): ?array
    {
        $saved = AgentStep::query()->where('run_id', $context->run->id)->where('step_name', $stepName)->where('status', 'completed')->first();
        if ($saved !== null) {
            return $saved->output_payload;
        }
        $context->run->refresh();
        if ($context->run->status === 'cancelled') {
            return null;
        }
        // Maksimal satu generasi baru per job; hasil yang sudah selesai boleh dipakai ulang sebelum giliran berikutnya.
        if ($generated) {
            throw new AnalysisPendingException('Checkpoint analisis tersimpan; lanjutkan bagian berikutnya pada job berikutnya.');
        }
        $generated = true;
        $analysis = $this->generate($context, $input)->output;
        // Saat agregasi, kutipan hanya boleh berasal dari referensi bagian yang telah lolos pemeriksaan sebelumnya.
        $allowed = array_values(array_merge(...array_column($parts, 'evidence_references')));
        foreach ($parts as $part) {
            foreach ($part['research_gaps'] ?? [] as $gap) {
                array_push($allowed, ...$gap['evidence_references']);
            }
        }
        $evidence = $this->verifyReferences($context, $paperId, $analysis['evidence_references'], $chunkIds, $allowed);
        $invalid = $evidence['invalid'];
        $gapReferences = [];
        foreach ($analysis['research_gaps'] as &$gap) {
            $checked = $this->verifyReferences($context, $paperId, $gap['evidence_references'], $chunkIds, $allowed);
            $gap['evidence_references'] = $checked['valid'];
            $gap['review_status'] = $checked['valid'] !== [] && $checked['invalid'] === [] ? 'needs_human_review' : 'insufficient_evidence';
            array_push($gapReferences, ...$checked['valid']);
            array_push($invalid, ...$checked['invalid']);
        }
        unset($gap);
        $rejectedCount = count($invalid) + array_sum(array_column($parts, 'rejected_reference_count'));
        $invalid = array_merge($invalid, ...array_column($parts, 'invalid_references'));
        $analysis['evidence_references'] = array_slice(array_values(array_unique(array_merge($gapReferences, $evidence['valid']), SORT_REGULAR)), 0, 30);
        // Batasi rincian referensi ditolak sampai 30, tetapi pertahankan jumlah seluruh penolakan untuk status bukti.
        $analysis['invalid_references'] = array_slice($invalid, 0, 30);
        $analysis['rejected_reference_count'] = $rejectedCount;
        $analysis['analysis_status'] = $analysis['evidence_references'] === [] || $rejectedCount > 0 ? 'insufficient_evidence' : 'supported';
        $analysis['source_access_level'] = $input['source_access_level'];

        return DB::transaction(function () use ($context, $paperId, $stepName, $input, $analysis): ?array {
            ResearchProject::query()->whereKey($context->project->id)->lockForUpdate()->firstOrFail();
            $run = ResearchRun::query()->whereKey($context->run->id)->where('project_id', $context->project->id)->lockForUpdate()->firstOrFail();
            if ($run->status === 'cancelled') {
                return null;
            }
            AgentStep::query()->updateOrCreate(['run_id' => $context->run->id, 'step_name' => $stepName], [
                'agent_name' => $this->name(), 'status' => 'completed',
                'input_payload' => ['mode' => $input['mode'], 'paper_id' => $paperId, 'source_signature' => $input['source_signature'], 'chunk_ids' => array_column($input['chunks'] ?? [], 'id')],
                'output_payload' => $analysis, 'completed_at' => now(),
            ]);
            $state = $run->workflow_state ?? [];
            if (($state['execution_mode'] ?? null) === 'independent' && isset($state['analysis_progress'])) {
                $state['analysis_progress']['completed'] = min($state['analysis_progress']['total'] - 1, $state['analysis_progress']['completed'] + 1);
                $run->update(['workflow_state' => $state]);
            }

            return $analysis;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $references
     * @param  list<int>|null  $chunkIds
     * @param  list<array<string, mixed>>  $allowed
     * @return array{valid: list<array<string, mixed>>, invalid: list<array<string, mixed>>}
     */
    private function verifyReferences(AgentContext $context, int $paperId, array $references, ?array $chunkIds, array $allowed): array
    {
        // Batch dan hasil celah memakai batas sumber yang sama; agregasi wajib menyalin kutipan bagian yang telah diperiksa.
        $inScope = fn (array $reference): bool => $reference['paper_id'] === $paperId && ($chunkIds !== null
            ? in_array($reference['chunk_id'], $chunkIds, true)
            : count(array_filter($allowed, fn (array $source): bool => $source['paper_id'] === $reference['paper_id'] && $source['chunk_id'] === $reference['chunk_id'] && $source['quote'] === $reference['quote'])) > 0);
        $evidence = $this->tools->verifyEvidence($context, array_values(array_filter($references, $inScope)));
        $evidence['invalid'] = array_merge(array_values(array_filter($references, fn (array $reference): bool => ! $inScope($reference))), $evidence['invalid']);

        return $evidence;
    }
}
