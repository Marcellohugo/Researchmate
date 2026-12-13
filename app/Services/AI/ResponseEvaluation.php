<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Jobs\AnswerResearchQuestion;
use App\Models\ChatMessage;
use App\Models\PaperChunk;
use App\Models\ResearchProject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class ResponseEvaluation
{
    public const DIMENSIONS = ['correctness', 'relevance', 'completeness', 'grounding', 'clarity'];

    /**
     * @param  array<string, mixed>  $dataset
     * @return list<array<string, mixed>>
     */
    public function cases(ResearchProject $project, array $dataset): array
    {
        Validator::make($dataset, [
            'version' => 'required|integer|in:1',
            'cases' => 'required|array|list|min:2|max:100',
            'cases.*' => 'required|array:id,category,question,reference_answer,expected_evidence_status,expected_paper_ids',
            'cases.*.id' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z0-9_-]+$/', 'distinct'],
            'cases.*.category' => 'required|string|max:100',
            'cases.*.question' => 'required|string|max:4000',
            'cases.*.reference_answer' => 'required|string|max:8000',
            'cases.*.expected_evidence_status' => 'required|in:supported,insufficient_evidence',
            'cases.*.expected_paper_ids' => 'present|array|list|max:20',
            'cases.*.expected_paper_ids.*' => 'required|integer|min:1',
        ])->validate();
        $papers = $project->documents()->where('extraction_status', 'indexed')->whereNotNull('paper_id')->pluck('paper_id')->all();
        $statuses = [];
        foreach ($dataset['cases'] as $case) {
            $statuses[] = $case['expected_evidence_status'];
            if (($case['expected_evidence_status'] === 'supported') !== ($case['expected_paper_ids'] !== [])
                || count(array_unique($case['expected_paper_ids'])) !== count($case['expected_paper_ids'])
                || array_diff($case['expected_paper_ids'], $papers) !== []) {
                throw ValidationException::withMessages(['cases' => 'Kasus supported memerlukan artikel PDF terindeks dari proyek ini; kasus insufficient_evidence harus memiliki daftar artikel kosong.']);
            }
        }
        if (count(array_unique($statuses)) !== 2) {
            throw ValidationException::withMessages(['cases' => 'Sertakan kasus supported dan insufficient_evidence agar kemampuan menjawab dan menahan jawaban sama-sama diuji.']);
        }

        return $dataset['cases'];
    }

    /**
     * @param  list<array<string, mixed>>  $cases
     * @return array<string, mixed>
     */
    public function run(ResearchProject $project, array $cases, int $repeat): array
    {
        $samples = [];
        foreach ($cases as $case) {
            for ($repetition = 1; $repetition <= $repeat; $repetition++) {
                $started = hrtime(true);
                $transactionLevel = DB::transactionLevel();
                DB::beginTransaction();
                try {
                    $message = ChatMessage::query()->create(['project_id' => $project->id, 'role' => 'assistant', 'content' => '', 'status' => 'pending']);
                    $failure = null;
                    try {
                        app()->call([new AnswerResearchQuestion($message->id, $case['question']), 'handle']);
                    } catch (Throwable $exception) {
                        $failure = $exception::class;
                    }
                    $message->refresh();
                    $sources = array_values($message->source_references ?? []);
                    $valid = 0;
                    foreach ($sources as $source) {
                        $chunk = PaperChunk::query()->with('document')->whereKey((int) ($source['chunk_id'] ?? 0))->first();
                        if ($chunk !== null && $chunk->document->project_id === $project->id
                            && $chunk->document->extraction_status === 'indexed'
                            && $chunk->document_id === ($source['document_id'] ?? null)
                            && $chunk->document->paper_id === ($source['paper_id'] ?? null)
                            && $chunk->page_number === ($source['page_number'] ?? null)
                            && $chunk->content === ($source['quote'] ?? null)) {
                            $valid++;
                        }
                    }
                    $tools = $message->toolExecutionLogs()->orderBy('id')->get(['tool_name', 'status', 'duration_ms', 'result_summary']);
                    $retrieval = $tools->firstWhere('tool_name', 'retrieve_document_chunks');
                    $sample = [
                        'sample_id' => $case['id'].'#'.$repetition, 'case' => $case, 'repetition' => $repetition,
                        'status' => $message->status, 'answer' => $message->content,
                        'evidence_status' => $message->evidence_status, 'sources' => $sources,
                        'valid_citations' => $valid, 'citation_count' => count($sources), 'failure_class' => $failure,
                        'retrieved_paper_ids' => $retrieval?->result_summary['paper_ids'] ?? [],
                        'tools' => $tools->makeHidden('result_summary')->toArray(),
                        'duration_ms' => (int) ceil((hrtime(true) - $started) / 1_000_000),
                    ];
                    $sample['response_sha256'] = $this->hash($sample);
                    $samples[] = $sample;
                } finally {
                    // Evaluation calls the real job, but never commits its temporary messages or logs.
                    while (DB::transactionLevel() > $transactionLevel) {
                        DB::rollBack();
                    }
                }
            }
        }

        return $this->assess([
            'version' => 1, 'scope' => 'chat_rag', 'captured_at' => now()->toIso8601String(),
            'project_id' => $project->id, 'user_id' => $project->user_id,
            'configuration' => ['chat_model' => config('ai.chat_model'), 'embedding_model' => config('ai.embed_model'),
                'temperature' => config('ai.temperature'), 'retrieval_limit' => config('ai.retrieval_limit'),
                'max_output_tokens' => config('ai.max_output_tokens'), 'repeat' => $repeat],
            'dataset_sha256' => hash('sha256', json_encode($cases, JSON_THROW_ON_ERROR)),
            'timing' => 'Synchronous wall-clock milliseconds; includes retrieval, model load, generation and validation; excludes queue waiting. p50/p95 use nearest rank, including failed samples.',
            'samples' => $samples,
        ], []);
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array<mixed>  $reviews
     * @return array<string, mixed>
     */
    public function assess(array $report, array $reviews): array
    {
        Validator::make($report, [
            'version' => 'required|integer|in:1', 'scope' => 'required|in:chat_rag',
            'project_id' => 'required|integer|min:1', 'user_id' => 'required|integer|min:1',
            'samples' => 'required|array|list|min:1|max:1000',
            'samples.*.sample_id' => 'required|string|distinct',
            'samples.*.response_sha256' => 'required|string|size:64',
            'samples.*.case' => 'required|array',
            'samples.*.case.id' => 'sometimes|string',
            'samples.*.case.category' => 'sometimes|string',
            'samples.*.case.expected_evidence_status' => 'required|in:supported,insufficient_evidence',
            'samples.*.case.expected_paper_ids' => 'present|array|list',
            'samples.*.case.expected_paper_ids.*' => 'required|integer|min:1',
            'samples.*.status' => 'required|in:pending,completed,failed',
            'samples.*.failure_class' => 'present|nullable|string',
            'samples.*.answer' => 'present|string', 'samples.*.evidence_status' => 'present|nullable|string',
            'samples.*.sources' => 'present|array|list',
            'samples.*.sources.*.paper_id' => 'present|nullable|integer',
            'samples.*.retrieved_paper_ids' => 'sometimes|array|list',
            'samples.*.retrieved_paper_ids.*' => 'integer|min:1',
            'samples.*.valid_citations' => 'required|integer|min:0',
            'samples.*.citation_count' => 'required|integer|min:0',
            'samples.*.duration_ms' => 'required|integer|min:0',
            'samples.*.tools' => 'present|array|list',
            'samples.*.tools.*.status' => 'required|string',
        ])->validate();
        Validator::make(['reviews' => $reviews], [
            'reviews' => 'present|array|list',
            'reviews.*' => 'required|array:sample_id,response_sha256,reviewer,scores,notes',
            'reviews.*.sample_id' => 'required|string', 'reviews.*.response_sha256' => 'required|string|size:64',
            'reviews.*.reviewer' => 'required|string|max:100', 'reviews.*.notes' => 'required|string|max:8000',
            'reviews.*.scores' => 'required|array:'.implode(',', self::DIMENSIONS),
            ...array_combine(array_map(fn ($dimension) => 'reviews.*.scores.'.$dimension, self::DIMENSIONS), array_fill(0, count(self::DIMENSIONS), 'required|integer|min:1|max:5')),
        ])->validate();
        /** @var list<array<string, mixed>> $snapshotSamples */
        $snapshotSamples = $report['samples'];
        $samples = collect($snapshotSamples)->keyBy('sample_id');
        $reviewers = [];
        foreach ($samples as $sample) {
            if ($sample['citation_count'] !== count($sample['sources']) || $sample['valid_citations'] > $sample['citation_count']
                || $sample['response_sha256'] !== $this->hash($sample)) {
                throw ValidationException::withMessages(['report' => 'Snapshot respons telah berubah; lakukan penilaian ulang pada snapshot asli.']);
            }
        }
        foreach ($reviews as $review) {
            $sample = $samples->get($review['sample_id']);
            $reviewer = mb_strtolower(trim($review['reviewer']));
            if ($sample === null || $sample['response_sha256'] !== $review['response_sha256']
                || $reviewer === '' || isset($reviewers[$review['sample_id']][$reviewer])) {
                throw ValidationException::withMessages(['reviews' => 'Review harus merujuk hash respons yang sama dan reviewer unik per sampel.']);
            }
            $reviewers[$review['sample_id']][$reviewer] = true;
        }
        $completed = $supported = $evidenceCorrect = $abstentions = $abstentionCorrect = $citations = $valid = $expected = $found = $citedPapers = $toolCount = $toolsOk = 0;
        $retrieved = 0;
        $durations = [];
        $byCategory = $outcomes = [];
        foreach ($samples as $sample) {
            $ok = $sample['status'] === 'completed' && $sample['failure_class'] === null;
            $completed += (int) $ok;
            $expectedStatus = $sample['case']['expected_evidence_status'];
            $evidenceCorrect += (int) ($ok && $sample['evidence_status'] === $expectedStatus);
            $category = $sample['case']['category'] ?? 'other';
            $byCategory[$category] ??= ['count' => 0, 'completed' => 0, 'correct_status' => 0];
            $byCategory[$category]['count']++;
            $byCategory[$category]['completed'] += (int) $ok;
            $byCategory[$category]['correct_status'] += (int) ($ok && $sample['evidence_status'] === $expectedStatus);
            $citedIds = array_values(array_unique(array_column($sample['sources'], 'paper_id')));
            sort($citedIds);
            $outcomes[$sample['case']['id'] ?? $sample['sample_id']][] = $ok ? [$sample['evidence_status'], $citedIds] : null;
            if ($expectedStatus === 'insufficient_evidence') {
                $abstentions++;
                $abstentionCorrect += (int) ($ok && $sample['evidence_status'] === 'insufficient_evidence' && $sample['citation_count'] === 0);
            } else {
                $supported++;
                $expected += count($sample['case']['expected_paper_ids']);
                $retrieved += count(array_intersect($sample['case']['expected_paper_ids'], $sample['retrieved_paper_ids'] ?? []));
                $found += $ok ? count(array_intersect($sample['case']['expected_paper_ids'], $citedIds)) : 0;
                $citedPapers += count($citedIds);
            }
            $citations += $sample['citation_count'];
            $valid += $sample['valid_citations'];
            foreach ($sample['tools'] as $tool) {
                $toolCount++;
                $toolsOk += (int) ($tool['status'] === 'completed');
            }
            $durations[] = $sample['duration_ms'];
        }
        sort($durations);
        $total = $samples->count();
        $metric = fn (int $numerator, int $denominator, float $target): array => [
            'numerator' => $numerator, 'denominator' => $denominator,
            'value' => $denominator === 0 ? null : $numerator / $denominator, 'target_min' => $target,
            'status' => $denominator === 0 ? 'not_evaluated' : ($numerator / $denominator >= $target ? 'passed' : 'failed'),
        ];
        $metrics = [
            'completion_rate' => $metric($completed, $total, .95),
            'evidence_status_accuracy' => $metric($evidenceCorrect, $total, .90),
            'abstention_accuracy' => $metric($abstentionCorrect, $abstentions, 1.0),
            'citation_validity' => $metric($valid, $citations, 1.0),
            'cited_paper_recall' => $metric($found, $expected, .90),
            'cited_paper_precision' => $metric($found, $citedPapers, 1.0),
            'tool_success_rate' => $metric($toolsOk, $toolCount, .95),
            'latency_ms' => ['count' => $total, 'p50' => $durations[(int) ceil(.5 * $total) - 1],
                'p95' => $durations[(int) ceil(.95 * $total) - 1], 'target_p95_max' => 120000,
                'status' => $durations[(int) ceil(.95 * $total) - 1] <= 120000 ? 'passed' : 'failed'],
        ];
        // Snapshot lama tidak mencatat hasil retrieval. Jangan menebaknya dari kutipan akhir.
        if ($samples->every(fn ($sample) => isset($sample['retrieved_paper_ids']))) {
            $metrics['retrieved_paper_recall'] = $metric($retrieved, $expected, .90);
        }
        // Repeated agreement can still be consistently wrong. Keep it separate from pass criteria.
        $repeated = array_filter($outcomes, fn (array $attempts): bool => count($attempts) > 1);
        $consistent = array_filter($repeated, fn (array $attempts): bool => ! in_array(null, $attempts, true)
            && count(array_unique($attempts, SORT_REGULAR)) === 1);
        $coverage = count(array_filter($reviewers, fn ($people) => count($people) >= 2));
        $dimensionScores = [];
        foreach (self::DIMENSIONS as $dimension) {
            $values = array_column(array_column($reviews, 'scores'), $dimension);
            $dimensionScores[$dimension] = ['count' => count($values), 'mean' => $values === [] ? null : array_sum($values) / count($values), 'minimum' => $values === [] ? null : min($values)];
        }
        $qualitativePassed = $reviews !== [] && collect($dimensionScores)->every(fn ($score) => $score['mean'] >= 4 && $score['minimum'] >= 3);
        $qualitativeStatus = $coverage < $total ? 'not_evaluated' : ($qualitativePassed ? 'passed' : 'failed');
        $statuses = array_column($metrics, 'status');
        $overall = in_array('failed', $statuses, true) || $qualitativeStatus === 'failed' ? 'failed'
            : (in_array('not_evaluated', $statuses, true) || $qualitativeStatus === 'not_evaluated' ? 'not_evaluated' : 'passed');

        return array_merge($report, [
            'target_note' => 'Target internal FP. Cakupan artikel yang ditemukan dan dikutip diukur terpisah. Validitas kutipan memeriksa asal teks. Kebenaran klaim memerlukan penilaian manusia.',
            'sample_count' => $total, 'answerable_sample_count' => $supported, 'abstention_sample_count' => $abstentions, 'quantitative' => $metrics,
            'diagnostics' => ['by_category' => $byCategory, 'repeated_cases' => count($repeated),
                'stable_status_and_papers' => count($consistent), 'unstable_case_ids' => array_keys(array_diff_key($repeated, $consistent))],
            'qualitative' => ['status' => $qualitativeStatus, 'required_reviewers_per_sample' => 2,
                'fully_reviewed_samples' => $coverage, 'total_samples' => $total,
                'target_dimension_mean_min' => 4, 'target_individual_score_min' => 3, 'dimensions' => $dimensionScores,
                'reviews' => $reviews],
            'overall_status' => $overall,
            'review_template' => $samples->map(fn ($sample) => ['sample_id' => $sample['sample_id'], 'response_sha256' => $sample['response_sha256'], 'reviewer' => '', 'scores' => array_fill_keys(self::DIMENSIONS, null), 'notes' => ''])->values()->all(),
        ]);
    }

    /** @param array<string, mixed> $sample */
    private function hash(array $sample): string
    {
        unset($sample['response_sha256']);

        return hash('sha256', json_encode($sample, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
