<?php

namespace Tests\Feature;

use App\Agents\AnalysisAgent;
use App\Agents\DiscoveryAgent;
use App\Agents\ResearchGapAgent;
use App\Jobs\RunResearchWorkflow;
use App\Models\AgentStep;
use App\Models\Claim;
use App\Models\Document;
use App\Models\Paper;
use App\Models\PaperAnalysis;
use App\Models\PaperChunk;
use App\Models\ResearchProject;
use App\Models\ResearchRun;
use App\Models\User;
use App\Services\AI\AgentContext;
use App\Services\AI\AgentOrchestrator;
use App\Services\AI\OllamaService;
use App\Services\AI\ToolRegistry;
use App\Services\AI\WorkflowStateManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GatewayFixture;
use Tests\TestCase;

/** Memeriksa ResearchWorkflowTest melalui kondisi awal, aksi yang dijalankan, serta assertion hasil dan efek samping. */
class ResearchWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const QUOTE = 'Mahasiswa menggunakan AI untuk membandingkan argumen sebelum mengambil keputusan.';

    // Siapkan artikel, PDF terindeks, serta chunk bukti yang sah untuk test analisis/workflow.
    private function source(ResearchProject $project): PaperChunk
    {
        $paper = Paper::query()->create(['title' => 'Dokumen uji alur lokal', 'abstract' => self::QUOTE, 'metadata_source' => 'test_fixture']);
        $project->papers()->attach($paper->id);
        $document = Document::query()->create(['project_id' => $project->id, 'paper_id' => $paper->id, 'original_filename' => 'uji.pdf', 'storage_path' => 'testing/uji.pdf', 'mime_type' => 'application/pdf', 'file_size' => 100, 'file_hash' => hash('sha256', (string) $project->id), 'extraction_status' => 'indexed', 'page_count' => 1]);

        return $document->chunks()->create(['chunk_index' => 0, 'page_number' => 1, 'content' => self::QUOTE]);
    }

    // Siapkan respons alat dan keluaran enam agen, termasuk variasi bukti unsupported atau sitasi palsu.
    private function fakeAgents(PaperChunk $chunk, bool $unsupported = false, bool $invalidCitation = false): void
    {
        $toolTurns = 0;
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::preventStrayRequests();
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake([OllamaService::ENDPOINT => function (Request $request) use ($chunk, $unsupported, $invalidCitation, &$toolTurns) {
            if (isset($request['tools'])) {
                $toolTurns++;

                return Http::response(['choices' => [['message' => $toolTurns % 2 === 1
                    ? ['role' => 'assistant', 'content' => '', 'tool_calls' => [['id' => 'call_search', 'type' => 'function', 'function' => ['name' => 'search_project_documents', 'arguments' => '{"query":"AI mahasiswa"}']]]]
                    : ['role' => 'assistant', 'content' => 'Koleksi tersedia.']]]], 200);
            }
            $properties = $request['response_format']['json_schema']['schema']['properties'];
            $reference = ['paper_id' => $chunk->document->paper_id, 'chunk_id' => $chunk->id, 'quote' => self::QUOTE];
            if (isset($properties['recommended_paper_count'])) {
                $output = ['research_question' => 'AI dan berpikir kritis', 'research_objectives' => ['Membandingkan temuan'], 'main_keywords' => ['AI'], 'alternative_keywords' => ['generative AI'], 'search_queries' => ['AI students'], 'inclusion_criteria' => ['Mahasiswa'], 'exclusion_criteria' => ['Di luar konteks'], 'recommended_paper_count' => 1, 'planning_notes' => 'Gunakan koleksi lokal.'];
            } elseif (isset($properties['discovered_paper_ids'])) {
                $output = ['discovered_paper_ids' => [$chunk->document->paper_id], 'ranking_notes' => 'Tersedia dalam proyek.', 'missing_metadata' => ['DOI']];
            } elseif (isset($properties['source_access_level'])) {
                $output = ['title' => 'Dokumen uji', 'research_objective' => 'Membandingkan argumen', 'methodology' => null, 'research_design' => null, 'sample' => null, 'variables' => null, 'main_findings' => 'AI digunakan untuk membandingkan argumen.', 'limitations' => null, 'recommendations' => null, 'article_synthesis' => null, 'research_gaps' => [], 'evidence_references' => [$reference], 'source_access_level' => 'full_text', 'analysis_status' => 'supported'];
            } elseif (isset($properties['synthesis'])) {
                $references = $unsupported ? [] : [$reference];
                if ($invalidCitation) {
                    $references[] = ['paper_id' => $chunk->document->paper_id, 'chunk_id' => 999999, 'quote' => self::QUOTE];
                }
                $output = ['common_topics' => ['Perbandingan argumen'], 'methodology_groups' => [], 'consistent_findings' => [], 'inconsistent_findings' => [], 'synthesis' => 'Dokumen melaporkan penggunaan AI untuk membandingkan argumen.', 'claims' => [['claim_text' => 'AI digunakan untuk membandingkan argumen.', 'evidence_references' => $references]]];
            } elseif (isset($properties['gaps'])) {
                $output = ['gaps' => [['gap_title' => 'Kandidat pengujian konteks lain', 'gap_category' => 'contextual', 'gap_description' => 'Koleksi terbatas pada konteks yang tersedia.', 'supporting_paper_ids' => [$chunk->document->paper_id], 'evidence_references' => [$reference], 'rationale' => 'Perlu studi lanjutan.', 'proposed_research_question' => 'Bagaimana hasil pada konteks lain?', 'suggested_methodology' => null, 'limitations' => 'Satu dokumen uji, bukan klaim universal.', 'review_status' => 'needs_human_review']]];
            } else {
                $output = ['checks' => [['claim_id' => Claim::query()->latest('id')->first()->id, 'status' => 'verified', 'feedback' => 'Sesuai kutipan.']], 'revision_requested' => false, 'feedback' => $unsupported ? 'Tidak ada klaim yang memerlukan revisi.' : 'Tinjau hasil; metodologi belum dilaporkan.'];
            }

            return Http::response(GatewayFixture::chat(json_encode($output)), 200);
        }]);
    }

    // Jalankan orchestrator sampai checkpoint pengguna atau keadaan akhir, dengan batas iterasi.
    private function advance(ResearchRun $run): void
    {
        for ($iteration = 0; $iteration < 15; $iteration++) {
            $run->refresh();
            if (in_array($run->status, ['awaiting_paper_selection', 'awaiting_approval', 'completed'], true)) {
                return;
            }
            app(AgentOrchestrator::class)->run($run);
        }
        $this->fail('Alur tidak mencapai checkpoint dalam batas tahap.');
    }

    // Skenario: Workflow offline menjalankan kontrak alat dan berhenti pada seleksi artikel serta persetujuan.
    public function test_offline_workflow_executes_real_tool_calls_then_requires_selection_and_approval(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Queue::fake();
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Storage::fake('local');
        $project = ResearchProject::factory()->create();
        $chunk = $this->source($project);
        $this->fakeAgents($chunk);
        $states = app(WorkflowStateManager::class);
        $run = $states->start($project);
        $this->advance($run);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame('awaiting_paper_selection', $run->fresh()->status);
        $this->assertDatabaseHas('agent_steps', ['run_id' => $run->id, 'agent_name' => 'discovery', 'status' => 'completed']);
        $this->assertSame(1, $run->fresh()->workflow_state['tool_call_count']);
        $this->assertCount(1, Http::recorded(fn (Request $request) => isset($request['tools'])));
        $run = $states->select($project, [$chunk->document->paper_id]);
        $this->advance($run);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame('awaiting_approval', $run->fresh()->status);
        $this->assertDatabaseHas('claims', ['run_id' => $run->id, 'verification_status' => 'verified']);
        $this->assertDatabaseHas('papers', ['id' => $chunk->document->paper_id, 'metadata_verification_status' => 'metadata_unverified']);
        $this->assertDatabaseCount('paper_analyses', 1);
        $this->assertDatabaseCount('research_gaps', 1);
        Http::assertSent(fn (Request $request) => collect($request['messages'])->contains(fn ($message) => ($message['role'] ?? '') === 'tool'));
        Http::assertNotSent(fn (Request $request) => ! str_starts_with($request->url(), 'http://127.0.0.1:11434/v1/'));
        $verification = Http::recorded(fn (Request $request) => isset($request['response_format']['json_schema']['schema']['properties']['checks']))->last()[0];
        $verificationInput = json_decode($verification['messages'][1]['content'], true, flags: JSON_THROW_ON_ERROR)['data'];
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertArrayNotHasKey('claims', $verificationInput['synthesis']);
        $this->assertSame(['id', 'claim_text', 'evidence'], array_keys($verificationInput['claims'][0]));
        $this->assertSame(['paper_id' => $chunk->document->paper_id, 'chunk_id' => $chunk->id, 'evidence_text' => self::QUOTE], $verificationInput['claims'][0]['evidence'][0]);
        $this->actingAs($project->user)->post(route('projects.reports.export', $project))->assertRedirect();
        $draft = Storage::disk('local')->get($project->artifacts()->first()->storage_path);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertStringContainsString('Draf; menunggu persetujuan pengguna.', $draft);
        $this->assertStringContainsString('Membandingkan temuan', $draft);
        $this->assertStringContainsString('Status metadata: '.__('evidence.metadata_unverified'), $draft);
        $this->assertStringContainsString('metodologi belum dilaporkan', $draft);
        $this->assertStringContainsString('Cakupan teks: 1 dari 1 potongan teks PDF dianalisis.', $draft);
        $this->assertStringContainsString('bukan jaminan kebenaran ilmiah', $draft);
        $this->post(route('projects.workflow.approve', $project), ['approval' => '1'])->assertRedirect(route('projects.show', $project).'#project-literature');
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame('completed', $run->fresh()->status);
        $this->post(route('projects.reports.export', $project))->assertRedirect();
        $artifact = $project->artifacts()->latest('id')->first();
        Storage::disk('local')->assertExists($artifact->storage_path);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertStringContainsString('Disetujui oleh pengguna.', Storage::disk('local')->get($artifact->storage_path));
        $this->get(route('projects.reports.download', [$project, $artifact]))->assertOk();
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        Queue::assertPushed(RunResearchWorkflow::class);
    }

    // Skenario: Klaim tanpa bukti tetap unsupported dan loop revisi dibatasi.
    public function test_unsupported_claims_cannot_be_marked_verified_and_revision_loop_is_bounded(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Queue::fake();
        $project = ResearchProject::factory()->create();
        $chunk = $this->source($project);
        $this->fakeAgents($chunk, true);
        $states = app(WorkflowStateManager::class);
        $run = $states->start($project);
        $this->advance($run);
        $run = $states->select($project, [$chunk->document->paper_id]);
        app(AgentOrchestrator::class)->run($run);
        $state = $run->fresh()->workflow_state;
        $state['analyzing']['analyses'][0]['invalid_references'] = [['paper_id' => $chunk->document->paper_id, 'chunk_id' => 999999, 'quote' => 'Kutipan ditolak.']];
        $run->update(['workflow_state' => $state]);
        $this->advance($run);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame('awaiting_approval', $run->fresh()->status);
        $this->assertSame(2, $run->fresh()->workflow_state['revision_count']);
        $this->assertTrue($run->fresh()->workflow_state['revision_limit_reached']);
        $this->assertDatabaseHas('claims', ['run_id' => $run->id, 'verification_status' => 'unsupported']);
        $this->assertDatabaseCount('claims', 1);
        $this->assertDatabaseCount('research_gaps', 1);
        $revision = Http::recorded(fn (Request $request) => isset($request['response_format']['json_schema']['schema']['properties']['synthesis']))->last()[0];
        $revisionInput = json_decode($revision['messages'][1]['content'], true, flags: JSON_THROW_ON_ERROR)['data'];
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame(['analyzing', 'revision_feedback'], array_keys($revisionInput));
        $this->assertStringContainsString('[unsupported] AI digunakan untuk membandingkan argumen.: Sesuai kutipan.', $revisionInput['revision_feedback']);
        $this->assertStringNotContainsString('Tidak ada klaim yang memerlukan revisi.', $revisionInput['revision_feedback']);
        $this->assertSame('Tidak ada klaim yang memerlukan revisi.', $run->fresh()->workflow_state['verifying']['model_feedback']);
        $this->assertEquals(['paper_id' => $chunk->document->paper_id, 'chunk_id' => $chunk->id, 'document_id' => $chunk->document_id, 'page_number' => 1, 'quote' => self::QUOTE], $revisionInput['analyzing']['analyses'][0]['evidence_references'][0]);
        $this->assertArrayNotHasKey('invalid_references', $revisionInput['analyzing']['analyses'][0]);
        $this->assertSame(1, $revisionInput['analyzing']['analyses'][0]['invalid_reference_count']);
        $this->assertSame('Kutipan ditolak.', $run->fresh()->workflow_state['analyzing']['analyses'][0]['invalid_references'][0]['quote']);
    }

    // Skenario: Run ganda dan artikel asing ditolak saat start/seleksi.
    public function test_duplicate_start_and_foreign_paper_selection_are_rejected(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Queue::fake();
        $project = ResearchProject::factory()->create();
        $states = app(WorkflowStateManager::class);
        $run = $states->start($project);
        $this->actingAs($project->user)->post(route('projects.workflow.start', $project))->assertSessionHasErrors('workflow');
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertDatabaseCount('research_runs', 1);
        $other = ResearchProject::factory()->create();
        $foreign = $this->source($other);
        $run->update(['status' => 'awaiting_paper_selection']);
        $this->post(route('projects.literature.select', $project), ['paper_ids' => [$foreign->document->paper_id]])->assertSessionHasErrors('paper_ids');
        $this->actingAs(User::factory()->create())->post(route('projects.workflow.resume', $project))->assertForbidden();
    }

    // Skenario: Kutipan palsu tetap ditandai walaupun kutipan lain valid.
    public function test_fabricated_citation_remains_flagged_when_another_citation_is_valid(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Queue::fake();
        $project = ResearchProject::factory()->create();
        $chunk = $this->source($project);
        $this->fakeAgents($chunk, invalidCitation: true);
        $states = app(WorkflowStateManager::class);
        $run = $states->start($project);
        $this->advance($run);
        $run = $states->select($project, [$chunk->document->paper_id]);
        $this->advance($run);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertDatabaseHas('claims', ['run_id' => $run->id, 'verification_status' => 'insufficient_evidence']);
        $this->assertDatabaseCount('claim_evidence', 1);
        $this->assertSame(2, $run->fresh()->workflow_state['revision_count']);
    }

    // Skenario: Kegagalan menyimpan checkpoint/error dan batas retry menghentikan inferensi berikutnya.
    public function test_failed_jobs_preserve_step_and_retry_limit_stops_further_model_requests(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Queue::fake();
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake([OllamaService::ENDPOINT => Http::response([], 500)]);
        $project = ResearchProject::factory()->create();
        $run = app(WorkflowStateManager::class)->start($project);
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                app(AgentOrchestrator::class)->run($run);
                $this->fail('Kegagalan Ollama lokal harus dilaporkan.');
            } catch (\RuntimeException $exception) {
                // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
                $this->assertStringContainsString('Ollama lokal', $exception->getMessage());
            }
        }
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame(3, $run->fresh()->retry_count);
        $this->assertCount(3, $run->fresh()->workflow_state['failures']);
        $this->assertSame('planning', $run->fresh()->workflow_state['failures'][0]['stage']);
        app(AgentOrchestrator::class)->run($run);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        Http::assertSentCount(3);
        $this->assertDatabaseCount('agent_steps', 1);
        $this->actingAs($project->user)->post(route('projects.workflow.resume', $project))->assertRedirect();
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame('planning', $run->fresh()->status);
        $this->assertSame(0, $run->fresh()->retry_count);
    }

    // Skenario: Checkpoint completed sebelum crash dipakai ulang tanpa mengulang tahap.
    public function test_completed_step_survives_crash_before_transition_and_is_reused(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Queue::fake();
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::preventStrayRequests();
        $project = ResearchProject::factory()->create();
        $run = app(WorkflowStateManager::class)->start($project);
        AgentStep::query()->create(['run_id' => $run->id, 'agent_name' => 'planner', 'step_name' => 'planning:0', 'status' => 'completed', 'output_payload' => ['research_question' => 'Hasil tersimpan'], 'completed_at' => now()]);
        (new RunResearchWorkflow($run->id))->handle(app(AgentOrchestrator::class));
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame('discovering', $run->fresh()->status);
        $this->assertSame('Hasil tersimpan', $run->fresh()->research_plan['research_question']);
        Http::assertNothingSent();
        $this->assertDatabaseCount('agent_steps', 1);
    }

    // Skenario: Registry menolak alat asing, jaringan offline, dan bukti lintas proyek.
    public function test_registry_rejects_unknown_tools_offline_network_and_cross_project_evidence(): void
    {
        $project = ResearchProject::factory()->create();
        $foreign = $this->source(ResearchProject::factory()->create());
        $run = app(WorkflowStateManager::class)->start($project);
        $context = new AgentContext($project, $run);
        $tools = app(ToolRegistry::class);
        $agent = app(DiscoveryAgent::class);
        $evidence = $tools->verifyEvidence($context, [['paper_id' => $foreign->document->paper_id, 'chunk_id' => $foreign->id, 'quote' => self::QUOTE]]);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame([], $evidence['valid']);
        $this->assertCount(1, $evidence['invalid']);
        foreach (['execute_shell', 'search_openalex'] as $name) {
            try {
                $tools->execute($agent, $name, ['query' => 'AI'], $context);
                $this->fail('Alat terlarang seharusnya ditolak.');
            } catch (\RuntimeException $exception) {
                // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
                $this->assertNotEmpty($exception->getMessage());
            }
        }
    }

    // Skenario: Run cancelled tidak memanggil model dan persetujuan memerlukan checkpoint yang tepat.
    public function test_cancelled_run_does_not_execute_models_and_approval_requires_checkpoint(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::preventStrayRequests();
        $project = ResearchProject::factory()->create();
        $states = app(WorkflowStateManager::class);
        $run = $states->start($project);
        $states->cancel($project);
        app(AgentOrchestrator::class)->run($run);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        Http::assertNothingSent();
        // Kegagalan berikut diharapkan; test lulus bila exception yang ditentukan muncul.
        $this->expectException(ValidationException::class);
        $states->approve($project);
    }

    // Skenario: Analisis artikel completed dipulihkan tanpa inferensi ulang.
    public function test_analysis_recovers_a_completed_paper_without_repeating_inference(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Queue::fake();
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::preventStrayRequests();
        $project = ResearchProject::factory()->create();
        $chunk = $this->source($project);
        $paperId = $chunk->document->paper_id;
        $project->papers()->updateExistingPivot($paperId, ['is_selected' => true]);
        $run = app(WorkflowStateManager::class)->start($project);
        $run->update(['status' => 'analyzing', 'current_stage' => 'analyzing']);
        AgentStep::query()->create(['run_id' => $run->id, 'agent_name' => 'analysis', 'step_name' => 'analysis:paper:'.$paperId, 'status' => 'completed', 'output_payload' => ['paper_id' => $paperId, 'title' => 'Hasil sebelum worker berhenti', 'source_access_level' => 'full_text', 'analysis_status' => 'supported', 'article_synthesis' => null, 'research_gaps' => [], 'evidence_references' => []], 'completed_at' => now()]);
        app(AgentOrchestrator::class)->run($run);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame('synthesizing', $run->fresh()->status);
        $this->assertDatabaseCount('paper_analyses', 1);
        $this->assertDatabaseCount('agent_steps', 2);
        Http::assertNothingSent();
    }

    // Skenario: Hasil dan ekspor hanya memakai run terbaru.
    public function test_results_and_export_use_only_the_latest_run(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Storage::fake('local');
        $project = ResearchProject::factory()->create();
        $oldPaper = Paper::query()->create(['title' => 'Artikel lama', 'metadata_source' => 'test_fixture']);
        $newPaper = Paper::query()->create(['title' => 'Artikel terbaru', 'metadata_source' => 'test_fixture']);
        $project->papers()->attach([$oldPaper->id, $newPaper->id]);
        $oldRun = $project->runs()->create(['status' => 'completed', 'current_stage' => 'awaiting_approval', 'workflow_state' => []]);
        $newRun = $project->runs()->create(['status' => 'awaiting_approval', 'current_stage' => 'awaiting_approval', 'research_plan' => [], 'workflow_state' => ['synthesizing' => ['synthesis' => 'Sintesis terbaru.']]]);
        PaperAnalysis::query()->create(['project_id' => $project->id, 'paper_id' => $oldPaper->id, 'run_id' => $oldRun->id, 'structured_analysis' => ['title' => $oldPaper->title, 'methodology' => 'Metode analisis lama'], 'evidence_level' => 'abstract_only', 'analysis_model' => 'test']);
        PaperAnalysis::query()->create(['project_id' => $project->id, 'paper_id' => $newPaper->id, 'run_id' => $newRun->id, 'structured_analysis' => ['title' => $newPaper->title, 'methodology' => 'Metode analisis terbaru'], 'evidence_level' => 'abstract_only', 'analysis_model' => 'test']);
        $project->claims()->createMany([
            ['run_id' => $oldRun->id, 'claim_text' => 'Klaim lama'],
            ['run_id' => $newRun->id, 'claim_text' => 'Klaim terbaru'],
        ]);
        $project->gaps()->createMany([
            ['run_id' => $oldRun->id, 'title' => 'Celah lama', 'category' => 'contextual', 'description' => 'Lama', 'supporting_evidence' => ['paper_ids' => [$oldPaper->id]]],
            ['run_id' => $newRun->id, 'title' => 'Celah terbaru', 'category' => 'contextual', 'description' => 'Terbaru', 'supporting_evidence' => ['paper_ids' => [$newPaper->id]]],
        ]);

        $this->actingAs($project->user)->get(route('projects.show', $project))->assertOk()
            ->assertSee('Artikel terbaru')->assertSee('Artikel lama')
            ->assertSee('Metode analisis terbaru')->assertDontSee('Metode analisis lama')
            ->assertSee('Celah terbaru')->assertDontSee('Celah lama');
        $this->get(route('projects.reports', $project))->assertRedirect(route('projects.show', $project).'#project-literature');
        $this->post(route('projects.reports.export', $project))->assertRedirect();
        $artifact = $project->artifacts()->latest('id')->firstOrFail();
        $report = Storage::disk('local')->get($artifact->storage_path);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertStringContainsString('Artikel terbaru', $report);
        $this->assertStringNotContainsString('Artikel lama', $report);
        $this->assertStringContainsString('Klaim terbaru', $report);
        $this->assertStringNotContainsString('Klaim lama', $report);
    }

    // Skenario: Laporan mempertahankan snapshot pertanyaan run walau pengaturan proyek berubah.
    public function test_report_keeps_original_project_question_after_project_settings_change(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Storage::fake('local');
        $project = ResearchProject::factory()->create(['title' => 'Judul awal', 'research_question' => 'Pertanyaan awal']);
        $run = app(WorkflowStateManager::class)->start($project);
        $run->update(['status' => 'completed']);
        $project->update(['title' => 'Judul disunting', 'research_question' => 'Pertanyaan disunting']);

        $this->actingAs($project->user)->post(route('projects.reports.export', $project))->assertRedirect();
        $artifact = $project->artifacts()->firstOrFail();
        $report = Storage::disk('local')->get($artifact->storage_path);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame('Judul awal', $artifact->title);
        $this->assertStringContainsString('Pertanyaan awal', $report);
        $this->assertStringNotContainsString('Pertanyaan disunting', $report);
    }

    // Skenario: Pembatalan selama analisis mencegah penyimpanan checkpoint artikel.
    public function test_cancelling_during_analysis_does_not_save_a_paper_checkpoint(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Queue::fake();
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::preventStrayRequests();
        $project = ResearchProject::factory()->create();
        $chunk = $this->source($project);
        $project->papers()->updateExistingPivot($chunk->document->paper_id, ['is_selected' => true]);
        $states = app(WorkflowStateManager::class);
        $run = $states->start($project);
        $run->update(['status' => 'analyzing', 'current_stage' => 'analyzing']);
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake([OllamaService::ENDPOINT => function () use ($states, $project, $chunk) {
            $states->cancel($project);

            return Http::response(GatewayFixture::chat(json_encode([
                'title' => 'Hasil terlambat', 'research_objective' => null, 'methodology' => null, 'research_design' => null,
                'sample' => null, 'variables' => null, 'main_findings' => 'Analisis terlambat.', 'limitations' => null, 'recommendations' => null, 'article_synthesis' => null, 'research_gaps' => [],
                'evidence_references' => [['paper_id' => $chunk->document->paper_id, 'chunk_id' => $chunk->id, 'quote' => self::QUOTE]],
                'source_access_level' => 'full_text', 'analysis_status' => 'supported',
            ])));
        }]);

        app(AgentOrchestrator::class)->run($run);

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame('cancelled', $run->fresh()->status);
        $this->assertDatabaseCount('paper_analyses', 0);
        $this->assertDatabaseMissing('agent_steps', ['run_id' => $run->id, 'step_name' => 'analysis:paper:'.$chunk->document->paper_id]);
        Queue::assertNothingPushed();
    }

    // Skenario: Analisis parsial mengantrekan batch berikutnya tanpa mencatat kegagalan.
    public function test_partial_analysis_dispatches_the_next_batch_without_recording_a_failure(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Queue::fake();
        $project = ResearchProject::factory()->create();
        $chunk = $this->source($project);
        $paperId = $chunk->document->paper_id;
        for ($index = 1; $index < 13; $index++) {
            $chunk->document->chunks()->create(['chunk_index' => $index, 'page_number' => $index + 1, 'content' => self::QUOTE]);
        }
        $project->papers()->updateExistingPivot($paperId, ['is_selected' => true]);
        $run = app(WorkflowStateManager::class)->start($project);
        $run->update(['status' => 'analyzing', 'current_stage' => 'analyzing']);
        $this->fakeAgents($chunk);

        app(AgentOrchestrator::class)->run($run);

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame('analyzing', $run->fresh()->status);
        $this->assertSame(0, $run->fresh()->retry_count);
        $this->assertDatabaseCount('paper_analyses', 0);
        $this->assertDatabaseHas('agent_steps', ['run_id' => $run->id, 'step_name' => 'analyzing:0', 'status' => 'pending']);
        $this->assertSame(1, $run->steps()->where('step_name', 'like', 'analysis:paper:%:batch:%')->where('status', 'completed')->count());
        Http::assertSentCount(1);
        Queue::assertPushed(RunResearchWorkflow::class, fn ($job) => $job->runId === $run->id);
    }

    // Skenario: Workflow menunggu dokumen selesai diindeks sebelum dapat dimulai.
    public function test_workflow_waits_for_document_indexing_before_start(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Queue::fake();
        $project = ResearchProject::factory()->create();
        $chunk = $this->source($project);
        $chunk->document->update(['extraction_status' => 'queued']);

        $this->actingAs($project->user)->post(route('projects.workflow.start', $project))->assertSessionHasErrors('workflow');
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertDatabaseCount('research_runs', 0);
        Queue::assertNothingPushed();

        $chunk->document->update(['extraction_status' => 'indexed']);
        $this->post(route('projects.workflow.start', $project))->assertSessionHasNoErrors();
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        Queue::assertPushed(RunResearchWorkflow::class);
    }

    /** @return array<string, array{string, bool}> */
    // Data provider memasangkan alat penulis hasil dan keadaan cancelled untuk memeriksa batas transaksi.
    public static function mutatingTools(): array
    {
        return [
            'save analysis' => ['save_paper_analysis', false], 'cancel analysis' => ['save_paper_analysis', true],
            'save gap' => ['save_research_gap', false], 'cancel gap' => ['save_research_gap', true],
        ];
    }

    #[DataProvider('mutatingTools')]
    // Skenario: Alat penulis hasil memeriksa pembatalan pada batas transaksi penyimpanan.
    public function test_mutating_tools_check_cancellation_at_the_save_boundary(string $tool, bool $cancel): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::preventStrayRequests();
        $project = ResearchProject::factory()->create();
        $chunk = $this->source($project);
        $paperId = $chunk->document->paper_id;
        $project->papers()->updateExistingPivot($paperId, ['is_selected' => true]);
        $states = app(WorkflowStateManager::class);
        $run = $states->start($project);
        Event::listen('eloquent.created: '.AgentStep::class, function (AgentStep $step) use ($run, $states, $project, $cancel): void {
            if ($cancel && $step->run_id === $run->id) {
                $states->cancel($project);
            }
        });
        $reference = ['paper_id' => $paperId, 'chunk_id' => $chunk->id, 'quote' => self::QUOTE];
        $arguments = $tool === 'save_paper_analysis'
            ? ['paper_id' => $paperId, 'analysis' => ['source_access_level' => 'full_text', 'evidence_references' => [$reference]]]
            : ['gap_title' => 'Celah uji', 'gap_category' => 'contextual', 'gap_description' => 'Perlu penelitian lanjutan.', 'evidence_references' => [$reference]];
        $agent = app($tool === 'save_paper_analysis' ? AnalysisAgent::class : ResearchGapAgent::class);
        try {
            app(ToolRegistry::class)->execute($agent, $tool, $arguments, new AgentContext($project, $run));
            // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
            $this->assertFalse($cancel, 'Tool seharusnya berhenti setelah pembatalan.');
        } catch (\RuntimeException $exception) {
            // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
            $this->assertTrue($cancel);
            $this->assertStringContainsString('Alur dibatalkan', $exception->getMessage());
        }

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertDatabaseCount('paper_analyses', $tool === 'save_paper_analysis' && ! $cancel ? 1 : 0);
        $this->assertDatabaseCount('research_gaps', $tool === 'save_research_gap' && ! $cancel ? 1 : 0);
        Http::assertNothingSent();
    }

    // Skenario: Budget alat bertahan dalam workflow_state dan menghentikan eksekusi setelah batas tercapai.
    public function test_tool_budget_is_persistent_and_stops_further_execution(): void
    {
        config(['ai.max_tool_calls' => 1]);
        $project = ResearchProject::factory()->create();
        $run = app(WorkflowStateManager::class)->start($project);
        $context = new AgentContext($project, $run);
        $tools = app(ToolRegistry::class);
        $agent = app(DiscoveryAgent::class);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame(['doi' => '10.1234/test'], $tools->execute($agent, 'normalize_doi', ['doi' => '10.1234/TEST'], $context));
        try {
            $tools->execute($agent, 'normalize_doi', ['doi' => '10.1234/other'], $context);
            $this->fail('Batas alat harus mencegah eksekusi berikutnya.');
        } catch (\RuntimeException $exception) {
            // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
            $this->assertStringContainsString('Batas eksekusi', $exception->getMessage());
        }
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame(1, $run->fresh()->workflow_state['tool_call_count']);
        $this->assertDatabaseCount('agent_steps', 1);
    }

    // Skenario: Bukti dan laporan privat hanya dapat diakses pemilik melalui proyek yang sesuai.
    public function test_evidence_and_report_download_are_scoped_to_owner_and_project(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Storage::fake('local');
        $project = ResearchProject::factory()->create();
        $other = ResearchProject::factory()->create();
        $foreignChunk = $this->source($other);
        $this->actingAs($project->user)->get(route('projects.evidence', [$project, $foreignChunk]))->assertNotFound();
        $this->get(route('projects.evidence', [$other, $foreignChunk]))->assertForbidden();
        $artifact = $project->artifacts()->create(['artifact_type' => 'markdown_report', 'storage_path' => 'users/'.$other->user_id.'/projects/'.$other->id.'/reports/11111111-1111-1111-1111-111111111111.md']);
        Storage::disk('local')->put($artifact->storage_path, 'Privat');
        $this->get(route('projects.reports.download', [$project, $artifact]))->assertNotFound();
    }

    // Skenario: Advisory lock PostgreSQL menserialkan worker dan dilepas saat koneksi ditutup.
    public function test_postgresql_lock_serializes_workers_and_releases_when_connection_closes(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Pemeriksaan kunci sesi memerlukan PostgreSQL nyata.');
        }
        config(['database.connections.advisory_test' => config('database.connections.pgsql')]);
        $second = DB::connection('advisory_test');
        $lockId = -203070901;
        try {
            // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
            $this->assertTrue($second->selectOne('SELECT pg_try_advisory_lock(?) AS acquired', [$lockId])->acquired);
            $this->assertFalse(DB::selectOne('SELECT pg_try_advisory_lock(?) AS acquired', [$lockId])->acquired);
            DB::purge('advisory_test');
            // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
            $this->assertTrue(DB::selectOne('SELECT pg_try_advisory_lock(?) AS acquired', [$lockId])->acquired);
        } finally {
            DB::selectOne('SELECT pg_advisory_unlock(?)', [$lockId]);
            DB::purge('advisory_test');
        }
    }
}
