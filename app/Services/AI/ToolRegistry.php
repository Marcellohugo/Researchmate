<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\AgentStep;
use App\Models\PaperAnalysis;
use App\Models\PaperChunk;
use App\Models\ResearchGap;
use App\Models\ResearchProject;
use App\Models\ResearchRun;
use App\Models\ToolExecutionLog;
use App\Services\Academic\CrossrefService;
use App\Services\Academic\OpenAlexService;
use App\Services\Academic\ProjectPaperMetadata;
use App\Services\Documents\AnalysisSourceService;
use App\Services\Documents\RetrievalService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Mendefinisikan alat agen, memeriksa izin dan argumen, mencatat eksekusi, serta memvalidasi bukti sebelum penyimpanan. */
class ToolRegistry
{
    /** Menyediakan layanan akademik, retrieval, dan metadata proyek untuk implementasi alat. */
    public function __construct(private OpenAlexService $openalex, private CrossrefService $crossref, private RetrievalService $retrieval, private ProjectPaperMetadata $metadata) {}

    /**
     * Menyatukan deskripsi, aturan validasi server, dan properti JSON setiap alat yang didukung.
     *
     * @return array<string, array<string, mixed>>
     */
    private function specifications(): array
    {
        return [
            'search_openalex' => ['description' => 'Cari metadata artikel nyata di OpenAlex, khusus mode daring.', 'rules' => ['query' => 'required|string|max:500'], 'properties' => ['query' => ['type' => 'string']]],
            'get_paper_metadata' => ['description' => 'Periksa DOI melalui Crossref, khusus mode daring.', 'rules' => ['doi' => 'required|string|max:255'], 'properties' => ['doi' => ['type' => 'string']]],
            'normalize_doi' => ['description' => 'Normalisasi DOI tanpa akses internet.', 'rules' => ['doi' => 'required|string|max:255'], 'properties' => ['doi' => ['type' => 'string']]],
            'search_project_documents' => ['description' => 'Urutkan artikel proyek menurut kecocokan isi dengan topik dan query. Skor kosong berarti dokumen belum mempunyai embedding yang sesuai.', 'rules' => ['query' => 'required|string|max:500'], 'properties' => ['query' => ['type' => 'string']]],
            'retrieve_document_chunks' => ['description' => 'Cari bagian dokumen proyek untuk mendukung analisis.', 'rules' => ['query' => 'required|string|max:1000'], 'properties' => ['query' => ['type' => 'string']]],
            'get_literature_matrix' => ['description' => 'Ambil analisis artikel terpilih yang sudah disimpan.', 'rules' => [], 'properties' => []],
            'verify_claim_evidence' => ['description' => 'Periksa kutipan dan kepemilikan sumber bukti.', 'rules' => ['references' => 'present|array|max:30'] + $this->referenceRules('references'), 'properties' => ['references' => $this->referenceSchema()]],
            'save_paper_analysis' => ['description' => 'Simpan analisis isi artikel lengkap dengan kutipan PDF tervalidasi.', 'rules' => ['paper_id' => 'required|integer', 'analysis' => 'required|array', 'analysis.evidence_references' => 'present|array|max:30', 'analysis.source_access_level' => 'required|in:full_text'] + $this->referenceRules('analysis.evidence_references'), 'properties' => ['paper_id' => ['type' => 'integer'], 'analysis' => ['type' => 'object']]],
            'save_research_gap' => ['description' => 'Simpan kandidat celah dengan referensi bukti proyek.', 'rules' => ['gap_title' => 'required|string|max:255', 'gap_category' => 'required|in:methodological,population,contextual,theoretical,empirical,contradictory', 'gap_description' => 'required|string|max:10000', 'evidence_references' => 'present|array|max:30'] + $this->referenceRules('evidence_references'), 'properties' => ['gap_title' => ['type' => 'string'], 'gap_category' => ['type' => 'string'], 'gap_description' => ['type' => 'string'], 'evidence_references' => $this->referenceSchema()]],
        ];
    }

    /**
     * Menyusun aturan Laravel untuk identitas artikel/potongan serta kutipan pada bidang referensi tertentu.
     *
     * @return array<string, string>
     */
    private function referenceRules(string $field): array
    {
        return [$field.'.*' => 'required|array', $field.'.*.paper_id' => 'required|integer|min:1', $field.'.*.chunk_id' => 'nullable|integer|min:1', $field.'.*.quote' => 'required|string|min:8|max:5000'];
    }

    /**
     * Mendefinisikan bentuk JSON referensi bukti tanpa properti tambahan.
     *
     * @return array<string, mixed>
     */
    private function referenceSchema(): array
    {
        return ['type' => 'array', 'maxItems' => 30, 'items' => ['type' => 'object', 'properties' => ['paper_id' => ['type' => 'integer'], 'chunk_id' => ['type' => ['integer', 'null']], 'quote' => ['type' => 'string']], 'required' => ['paper_id', 'chunk_id', 'quote'], 'additionalProperties' => false]];
    }

    /** @param list<string> $permissions
     * @return list<array<string, mixed>>
     */
    public function definitions(array $permissions): array
    {
        $definitions = [];
        foreach ($this->specifications() as $name => $spec) {
            if (in_array($name, $permissions, true)) {
                $definitions[] = ['type' => 'function', 'function' => [
                    'name' => $name, 'description' => $spec['description'],
                    'parameters' => ['type' => 'object', 'properties' => $spec['properties'] === [] ? new \stdClass : $spec['properties'], 'required' => array_keys($spec['properties']), 'additionalProperties' => false],
                ]];
            }
        }

        return $definitions;
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function execute(AgentInterface $agent, string $name, array $arguments, AgentContext $context): array
    {
        // Nama alat harus terdaftar dan ada dalam izin agen sebelum argumen divalidasi.
        $spec = $this->specifications()[$name] ?? null;
        if ($spec === null || ! in_array($name, $agent->permissions(), true)) {
            throw new \RuntimeException('Alat tidak dikenal atau tidak diizinkan untuk agen ini.');
        }
        // Aturan tipe/batas tetap dijalankan di server; properti ekstra ditolak walaupun model meminta alat.
        Validator::make($arguments, $spec['rules'])->validate();
        if (array_diff(array_keys($arguments), array_keys($spec['properties'])) !== []) {
            throw new \RuntimeException('Argumen alat di luar skema tidak diizinkan.');
        }
        $context->project->refresh();
        // Mode offline menolak akses OpenAlex/Crossref pada batas eksekusi, bukan hanya pada tampilan definisi alat.
        if ($context->project->research_mode === 'offline' && in_array($name, ['search_openalex', 'get_paper_metadata'], true)) {
            throw new \RuntimeException('Mode luring tidak mengizinkan akses API akademik.');
        }
        $context->run->refresh();
        if ($context->run->status === 'cancelled') {
            throw new \RuntimeException('Alur dibatalkan; eksekusi alat dihentikan.');
        }
        $state = $context->run->workflow_state ?? [];
        // Budget alat disimpan pada workflow_state sehingga retry job tidak mereset batas pemanggilan.
        $count = (int) ($state['tool_call_count'] ?? 0);
        if ($count >= (int) config('ai.max_tool_calls', 40)) {
            throw new \RuntimeException('Batas eksekusi alat untuk alur ini tercapai.');
        }
        $state['tool_call_count'] = $count + 1;
        $context->run->update(['workflow_state' => $state]);
        $started = microtime(true);
        $step = AgentStep::query()->create([
            'run_id' => $context->run->id, 'agent_name' => $agent->name(), 'step_name' => 'tool:'.$name.':'.Str::uuid(),
            'status' => 'running', 'input_payload' => $arguments, 'started_at' => now(),
        ]);
        $log = ToolExecutionLog::query()->create([
            'agent_step_id' => $step->id, 'loggable_type' => $step->getMorphClass(), 'loggable_id' => $step->id,
            'tool_name' => $name, 'status' => 'running', 'started_at' => now(),
            'input_summary' => ['argument_names' => array_keys($arguments)],
        ]);
        try {
            // Dispatch memakai daftar alat tetap; nama dari model tidak pernah dipakai sebagai pemanggilan kode bebas.
            $invoke = fn (): array => match ($name) {
                'search_openalex' => $this->search($context, (string) $arguments['query']),
                'get_paper_metadata' => ['metadata' => $this->crossref->metadata((string) $arguments['doi'])],
                'normalize_doi' => ['doi' => OpenAlexService::normalizeDoi((string) $arguments['doi'])],
                'search_project_documents' => $this->searchProjectDocuments($context->project, (string) $arguments['query']),
                'retrieve_document_chunks' => ['chunks' => $this->retrieval->retrieve($context->project, (string) $arguments['query'])],
                'get_literature_matrix' => ['analyses' => PaperAnalysis::query()->where('project_id', $context->project->id)->where('run_id', $context->run->id)->get()->toArray()],
                'verify_claim_evidence' => $this->verifyEvidence($context, $arguments['references']),
                'save_paper_analysis' => $this->saveAnalysis($context, $arguments),
                'save_research_gap' => $this->saveGap($context, $arguments),
                default => throw new \RuntimeException('Implementasi alat tidak tersedia.'),
            };
            $result = in_array($name, ['save_paper_analysis', 'save_research_gap'], true)
                // Alat yang menulis hasil mengunci proyek/run dan memeriksa pembatalan lagi tepat sebelum mutasi.
                ? DB::transaction(function () use ($context, $invoke): array {
                    ResearchProject::query()->whereKey($context->project->id)->lockForUpdate()->firstOrFail();
                    $run = ResearchRun::query()->whereKey($context->run->id)->where('project_id', $context->project->id)->lockForUpdate()->firstOrFail();
                    if ($run->status === 'cancelled') {
                        throw new \RuntimeException('Alur dibatalkan; penyimpanan hasil dihentikan.');
                    }

                    return $invoke();
                })
                : $invoke();
            $step->update(['status' => 'completed', 'output_payload' => $result, 'completed_at' => now(), 'duration_ms' => (int) ((microtime(true) - $started) * 1000)]);
            $log->update(['status' => 'completed', 'completed_at' => now(), 'duration_ms' => $step->duration_ms, 'result_summary' => ['result_keys' => array_keys($result)]]);

            return $result;
        } catch (\Throwable $exception) {
            $step->update(['status' => 'failed', 'error_message' => mb_substr($exception->getMessage(), 0, 2000), 'completed_at' => now(), 'duration_ms' => (int) ((microtime(true) - $started) * 1000)]);
            $log->update(['status' => 'failed', 'completed_at' => now(), 'duration_ms' => $step->duration_ms, 'error_message' => 'Pemanggilan alat gagal.']);
            throw $exception;
        }
    }

    /**
     * Memeringkat artikel berdokumen dalam proyek berdasarkan skor cuplikan dan menerapkan koreksi metadata.
     *
     * @return array{papers: list<array<string, mixed>>}
     */
    private function searchProjectDocuments(ResearchProject $project, string $query): array
    {
        $scores = [];
        if (config('ai.text_index_only', false) || PaperChunk::query()->whereNotNull('embedding')->where('embedding_model', (string) config('ai.embed_model'))
            ->whereHas('document', fn ($q) => $q->where('project_id', $project->id)->where('extraction_status', 'indexed'))->exists()) {
            foreach ($this->retrieval->retrieve($project, $query) as $chunk) {
                if ($chunk['paper_id'] !== null) {
                    // Skor artikel memakai skor tertinggi chunk yang ditemukan retrieval, lalu hasil dibatasi kembali ke koleksi proyek.
                    $scores[$chunk['paper_id']] = max($scores[$chunk['paper_id']] ?? -1.0, $chunk['score']);
                }
            }
        }
        $papers = $project->papers()->whereHas('documents', fn ($q) => $q->where('project_id', $project->id))
            ->limit((int) config('ai.max_papers', 20))->get()
            ->map(fn ($paper) => $this->metadata->apply($paper, $project)->only(['id', 'title', 'abstract', 'authors', 'publication_year', 'doi'])
                + ['topic_similarity' => $scores[$paper->id] ?? null])
            ->sortByDesc(fn (array $paper): float => (float) ($paper['topic_similarity'] ?? -2.0))->all();

        return ['papers' => array_values($papers)];
    }

    /**
     * Menelusuri OpenAlex sesuai rentang tahun proyek, menyimpan hasil, lalu mengembalikan metadata efektifnya.
     *
     * @return array<string, mixed>
     */
    private function search(AgentContext $context, string $query): array
    {
        $records = $this->openalex->search($query, $context->project->year_from, $context->project->year_to, (int) config('ai.max_papers', 20), fullTextOnly: true);

        $ids = $this->openalex->save($context->project, $records, $context->run);

        return ['paper_ids' => $ids, 'papers' => $context->project->papers()->whereIn('papers.id', $ids)->get()->map(fn ($paper) => $this->metadata->apply($paper, $context->project)->only(['id', 'title', 'abstract', 'authors', 'publication_year', 'doi']))->all()];
    }

    /** @param list<array<string, mixed>> $references
     * @return array{valid: list<array<string, mixed>>, invalid: list<array<string, mixed>>}
     */
    public function verifyEvidence(AgentContext $context, array $references): array
    {
        $valid = [];
        $invalid = [];
        if ($references === []) {
            return compact('valid', 'invalid');
        }
        $papers = $context->project->papers()->whereIn('papers.id', array_column($references, 'paper_id'));
        if (($context->run->workflow_state['execution_mode'] ?? null) === 'independent') {
            $papers->whereIn('papers.id', $context->run->workflow_state['paper_ids'] ?? []);
        } else {
            $papers->wherePivot('is_selected', true);
        }
        $owned = $papers->get(['papers.id', 'papers.abstract'])->keyBy('id');
        // Batch by source and chunk, retaining the exact pairing even for identical PDF passages.
        $chunks = PaperChunk::query()->join('documents', 'documents.id', '=', 'paper_chunks.document_id')
            ->where('documents.project_id', $context->project->id)->whereIn('documents.paper_id', $owned->keys())
            ->where('documents.extraction_status', 'indexed')
            ->whereIn('paper_chunks.id', array_column($references, 'chunk_id'))
            ->get(['paper_chunks.id', 'documents.paper_id', 'document_id', 'page_number', 'content'])
            ->keyBy(fn (PaperChunk $chunk): string => $chunk->getAttribute('paper_id').':'.$chunk->id);
        foreach ($references as $reference) {
            $paper = $owned->get($reference['paper_id'] ?? 0);
            $quote = $reference['quote'] ?? '';
            $chunk = isset($reference['chunk_id']) ? $chunks->get($paper?->id.':'.$reference['chunk_id']) : null;
            // Teks pembanding berasal dari chunk proyek atau abstrak asli; metadata suntingan tidak mengganti bukti sumber.
            $source = $chunk->content ?? ($paper->abstract ?? '');
            $normalized = is_string($quote) ? $this->clean($quote) : '';
            if ($paper !== null && mb_strlen($normalized) >= 8 && $this->containsQuote($this->clean($source), $normalized) && (! isset($reference['chunk_id']) || $chunk !== null)) {
                $valid[] = ['paper_id' => $paper->id, 'chunk_id' => $chunk?->id, 'document_id' => $chunk?->document_id, 'page_number' => $chunk?->page_number, 'quote' => $quote];
            } else {
                $invalid[] = $reference;
            }
        }

        return ['valid' => $valid, 'invalid' => $invalid];
    }

    private function containsQuote(string $source, string $quote): bool
    {
        if (! str_contains($source, $quote)) {
            return false;
        }
        // A substring starting at the second digit of 320 must not count as evidence for 20.
        $left = preg_match('/^\d/u', $quote) ? '(?<!\d)(?<!\d[.,])' : '';
        $right = preg_match('/\d$/u', $quote) ? '(?![.,]?\d)' : '';

        return ($left === '' && $right === '') || preg_match('/'.$left.preg_quote($quote, '/').$right.'/u', $source) === 1;
    }

    /** Menyamakan kapitalisasi dan spasi sebelum mencocokkan kutipan dengan sumber. */
    private function clean(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? ''));
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function saveAnalysis(AgentContext $context, array $arguments): array
    {
        $papers = $context->project->papers()->where('papers.id', $arguments['paper_id']);
        if (($context->run->workflow_state['execution_mode'] ?? null) === 'independent') {
            $papers->whereIn('papers.id', $context->run->workflow_state['paper_ids'] ?? []);
        } else {
            $papers->wherePivot('is_selected', true);
        }
        $paper = $papers->firstOrFail();
        $chunks = app(AnalysisSourceService::class)->forPaper($context->project, $paper);
        if ($chunks->isEmpty()) {
            throw new \RuntimeException('Analisis memerlukan isi artikel lengkap dari PDF yang sudah diindeks.');
        }
        $analysis = $arguments['analysis'];
        $isDocumentReference = fn (array $reference): bool => $reference['paper_id'] === $paper->id && in_array($reference['chunk_id'] ?? null, $chunks->modelKeys(), true);
        $references = array_values(array_filter($analysis['evidence_references'], $isDocumentReference));
        // Referensi abstrak, artikel lain, atau chunk yang belum terindeks tidak mendukung analisis teks lengkap.
        $wrongSource = array_values(array_filter($analysis['evidence_references'], fn (array $reference): bool => ! $isDocumentReference($reference)));
        $evidence = $this->verifyEvidence($context, $references);
        $evidence['invalid'] = array_merge($evidence['invalid'], $wrongSource);
        $analysis['source_access_level'] = 'full_text';
        $analysis['evidence_references'] = $evidence['valid'];
        $analysis['invalid_references'] = $evidence['invalid'];
        $analysis['analysis_status'] = $evidence['invalid'] !== [] || $evidence['valid'] === [] ? 'insufficient_evidence' : 'supported';
        $saved = PaperAnalysis::query()->updateOrCreate(['project_id' => $context->project->id, 'paper_id' => $paper->id, 'run_id' => $context->run->id], [
            'structured_analysis' => $analysis, 'evidence_level' => 'full_text', 'analysis_model' => config('ai.chat_model'),
        ]);

        return ['analysis_id' => $saved->id, 'evidence_status' => $analysis['analysis_status']];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function saveGap(AgentContext $context, array $arguments): array
    {
        $evidence = $this->verifyEvidence($context, $arguments['evidence_references']);
        $gap = ResearchGap::query()->updateOrCreate(['project_id' => $context->project->id, 'run_id' => $context->run->id, 'title' => $arguments['gap_title']], [
            'category' => $arguments['gap_category'], 'description' => $arguments['gap_description'],
            'rationale' => $arguments['rationale'] ?? null, 'proposed_question' => $arguments['proposed_research_question'] ?? null,
            'suggested_methodology' => $arguments['suggested_methodology'] ?? null,
            'supporting_evidence' => ['references' => $evidence['valid'], 'invalid_references' => $evidence['invalid'], 'paper_ids' => array_values(array_unique(array_column($evidence['valid'], 'paper_id'))), 'limitations' => $arguments['limitations'] ?? null],
            'review_status' => $evidence['valid'] === [] || $evidence['invalid'] !== [] ? 'insufficient_evidence' : 'needs_human_review',
        ]);

        return ['gap_id' => $gap->id, 'review_status' => $gap->review_status];
    }
}
