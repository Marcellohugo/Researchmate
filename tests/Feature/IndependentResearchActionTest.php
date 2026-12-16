<?php

namespace Tests\Feature;

use App\Jobs\RunResearchWorkflow;
use App\Models\Document;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Models\User;
use App\Services\AI\AgentOrchestrator;
use App\Services\AI\IndependentResearchActions;
use App\Services\AI\OllamaService;
use App\Services\AI\ProjectResearchResults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\GatewayFixture;
use Tests\TestCase;

class IndependentResearchActionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
    }

    public function test_polling_progress_does_not_consume_the_ai_action_limit(): void
    {
        $project = ResearchProject::factory()->create();
        $this->actingAs($project->user);
        for ($i = 0; $i < 12; $i++) {
            $this->getJson(route('api.projects.status', $project))->assertOk();
        }
        $this->post(route('projects.ai.store', $project), ['action' => 'planning'])
            ->assertRedirect()->assertSessionHasNoErrors();
        Queue::assertPushed(RunResearchWorkflow::class);
    }

    public function test_action_endpoint_requires_ownership_a_known_action_and_owned_article_input(): void
    {
        $project = ResearchProject::factory()->create();
        $foreign = $this->paper(ResearchProject::factory()->create());
        $this->actingAs(User::factory()->create())->post(route('projects.ai.store', $project), ['action' => 'planning'])->assertForbidden();
        $this->actingAs($project->user)->post(route('projects.ai.store', $project), ['action' => 'discovering'])->assertSessionHasErrors('action');
        $this->post(route('projects.ai.store', $project), ['action' => 'analyzing'])->assertSessionHasErrors('paper_id');
        $this->post(route('projects.ai.store', $project), ['action' => 'analyzing', 'paper_id' => $foreign->id])->assertSessionHasErrors('paper_ids');
        $this->post(route('projects.ai.store', $project), ['action' => 'identifying_gaps', 'paper_ids' => [$foreign->id]])->assertSessionHasErrors('paper_ids');
        $this->assertDatabaseCount('research_runs', 0);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_active_action_blocks_duplicate_requests_and_metadata_only_articles_are_rejected(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project, '   ');
        $this->actingAs($project->user)->post(route('projects.ai.store', $project), ['action' => 'analyzing', 'paper_id' => $paper->id])->assertSessionHasErrors('ai');
        $this->post(route('projects.ai.store', $project), ['action' => 'identifying_gaps', 'paper_ids' => [$paper->id]])->assertSessionHasErrors('ai');
        $this->assertDatabaseCount('research_runs', 0);

        $this->post(route('projects.ai.store', $project), ['action' => 'planning'])->assertSessionHasNoErrors();
        $this->post(route('projects.ai.store', $project), ['action' => 'planning'])->assertSessionHasErrors('ai');
        $this->assertDatabaseCount('research_runs', 1);
        Queue::assertPushed(RunResearchWorkflow::class, 1);
    }

    public function test_abstracts_and_old_abstract_analyses_never_substitute_for_full_article_sources(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project, null);
        $paper->update(['abstract' => 'Abstrak tersedia, tetapi bukan isi artikel lengkap.']);
        $oldRun = $project->runs()->create(['status' => 'completed']);
        $project->analyses()->create(['run_id' => $oldRun->id, 'paper_id' => $paper->id, 'analysis_model' => 'old', 'evidence_level' => 'abstract_only', 'structured_analysis' => ['paper_id' => $paper->id, 'source_access_level' => 'abstract_only', 'main_findings' => 'Temuan dari abstrak lama.']]);
        $this->actingAs($project->user);
        foreach (['analyzing', 'synthesizing', 'identifying_gaps'] as $action) {
            $this->post(route('projects.ai.store', $project), ['action' => $action, 'paper_id' => $paper->id, 'paper_ids' => [$paper->id]])->assertSessionHasErrors('ai');
        }
        $this->assertDatabaseCount('research_runs', 1);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_synthesis_uses_indexed_full_text_instead_of_a_provider_abstract_or_old_abstract_analysis(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project, 'Abstrak penyedia bukan hasil penelitian lengkap.');
        $chunk = $project->documents()->where('paper_id', $paper->id)->firstOrFail()->chunks()->firstOrFail();
        $chunk->update(['content' => 'Temuan asli dalam teks artikel lengkap.']);
        $oldRun = $project->runs()->create(['status' => 'completed']);
        $project->analyses()->create(['run_id' => $oldRun->id, 'paper_id' => $paper->id, 'analysis_model' => 'old', 'evidence_level' => 'abstract_only', 'structured_analysis' => ['paper_id' => $paper->id, 'main_findings' => 'Interpretasi abstrak lama.']]);

        $run = app(IndependentResearchActions::class)->start($project, 'synthesizing', [$paper->id]);

        $source = $run->workflow_state['input']['analyzing']['analyses'][0];
        $this->assertSame('full_text', $source['source_access_level']);
        $this->assertSame('Temuan asli dalam teks artikel lengkap.', $source['source_chunks'][0]['content']);
        $this->assertArrayNotHasKey('source_text', $source);
        $this->assertArrayNotHasKey('main_findings', $source);
        Http::assertNothingSent();
    }

    public function test_analysis_of_one_unselected_article_preserves_every_other_result_and_selection(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'offline']);
        $paper = $this->paper($project);
        $other = $this->paper($project, 'Sumber lain tidak boleh berubah.');
        $project->papers()->updateExistingPivot($other->id, ['is_selected' => true, 'analysis_status' => 'supported']);
        $oldRun = $project->runs()->create(['status' => 'completed']);
        $old = $project->analyses()->create(['run_id' => $oldRun->id, 'paper_id' => $other->id, 'analysis_model' => 'old-model', 'evidence_level' => 'abstract_only', 'structured_analysis' => ['paper_id' => $other->id, 'main_findings' => 'Hasil lama artikel lain.']]);
        $oldAttributes = $old->fresh()->getAttributes();
        $inputs = [];
        $this->fakeAnalysis($inputs);
        $run = app(IndependentResearchActions::class)->start($project, 'analyzing', [$paper->id]);
        Queue::fake();

        app(AgentOrchestrator::class)->run($run);

        $this->assertSame('completed', $run->fresh()->status);
        $this->assertDatabaseHas('paper_analyses', ['run_id' => $run->id, 'paper_id' => $paper->id]);
        $this->assertSame($oldAttributes, $old->fresh()->getAttributes());
        $this->assertFalse((bool) $project->papers()->where('papers.id', $paper->id)->firstOrFail()->pivot->is_selected);
        $this->assertTrue((bool) $project->papers()->where('papers.id', $other->id)->firstOrFail()->pivot->is_selected);
        $this->assertSame([$paper->id], array_column(array_column($inputs, 'paper'), 'id'));
        $results = app(ProjectResearchResults::class)->forProject($project)['analysesByPaper'];
        $this->assertSame($old->id, $results->get($other->id)->id);
        $this->assertSame($run->id, $results->get($paper->id)->run_id);
        $this->assertDatabaseCount('claims', 0);
        $this->assertDatabaseCount('research_gaps', 0);
        Queue::assertNothingPushed();
    }

    public function test_batch_validates_every_selection_before_queueing_any_article(): void
    {
        $project = ResearchProject::factory()->create();
        $pdf = $this->paper($project);
        $other = $this->paper($project);
        $withoutPdf = $this->paper($project, null);
        $foreign = $this->paper(ResearchProject::factory()->create());
        $url = route('projects.ai.store', $project);
        $this->actingAs($project->user);
        foreach ([
            [['paper_ids' => [$pdf->id, $withoutPdf->id]], 'ai'],
            [['paper_ids' => [$pdf->id, $foreign->id]], 'paper_ids'],
            [['paper_ids' => [$pdf->id, $pdf->id]], 'paper_ids.0'],
            [['paper_id' => $pdf->id, 'paper_ids' => [$other->id]], 'paper_ids'],
        ] as [$payload, $error]) {
            $this->post($url, $payload + ['action' => 'analyzing'])->assertSessionHasErrors($error);
        }
        config(['ai.max_papers' => 1]);
        $this->post($url, ['action' => 'analyzing', 'paper_ids' => [$pdf->id, $other->id]])->assertSessionHasErrors('paper_ids');
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('research_runs', 0);
    }

    public function test_batch_processes_only_selected_pdfs_in_order_and_can_retry_only_the_failed_article(): void
    {
        $project = ResearchProject::factory()->create();
        $last = $this->paper($project);
        $failed = $this->paper($project);
        $first = $this->paper($project);
        $this->paper($project);
        $url = route('projects.ai.store', $project);
        $page = route('projects.show', $project);
        $this->actingAs($project->user)->get($page)->assertOk()->assertSee('paperId in selectedPdfs');
        $payload = ['action' => 'analyzing', 'paper_ids' => [$first->id, $failed->id, $last->id]];
        $this->post($url, $payload)->assertSessionHasNoErrors()->assertRedirect($page.'#project-literature');
        $this->post($url, $payload)->assertSessionHasErrors('ai');
        $this->get($page)->assertOk()->assertSeeText('Analisis artikel 1 dari 3')->assertSeeText('Batalkan antrean')->assertSeeText('Dalam antrean');
        $run = $project->runs()->sole();
        $inputs = [];
        $this->fakeAnalysis($inputs);
        $orchestrator = app(AgentOrchestrator::class);
        $orchestrator->run($run);
        $orchestrator->run($run);
        $middle = $project->runs()->blocking()->sole();
        $this->assertSame([$failed->id], $middle->workflow_state['paper_ids']);
        $this->get($page)->assertOk()->assertSeeText('Analisis artikel 2 dari 3')->assertSeeText('33%');
        $this->assertSame([$first->id], app(ProjectResearchResults::class)->forProject($project)['analysesByPaper']->keys()->all());

        $job = new RunResearchWorkflow($middle->id);
        $job->failed(new \RuntimeException('Worker terhenti.'));
        $job->failed(new \RuntimeException('Worker terhenti.'));
        $final = $project->runs()->blocking()->sole();
        $this->get($page)->assertOk()->assertSeeText('Analisis artikel 3 dari 3')->assertSeeText('1 gagal');
        $orchestrator->run($final);
        $this->assertFalse($project->runs()->blocking()->exists());
        $this->assertSame([$first->id, $last->id], array_column(array_column($inputs, 'paper'), 'id'));
        $this->get($page)->assertOk()->assertSeeText('1 artikel gagal dianalisis.')->assertSee(route('projects.ai.retry', [$project, $middle]));
        $this->post(route('projects.ai.retry', [$project, $middle]))->assertSessionHasNoErrors();
        $retry = $project->runs()->blocking()->sole();
        $this->assertArrayNotHasKey('analysis_batch', $retry->workflow_state);
        $orchestrator->run($retry);
        $this->assertSame([$first->id, $last->id, $failed->id], array_column(array_column($inputs, 'paper'), 'id'));
        $this->assertDatabaseCount('paper_analyses', 3);
        Queue::assertPushed(RunResearchWorkflow::class, 4);
    }

    public function test_batch_cancel_during_handoff_stops_only_this_batch_and_preserves_completed_work(): void
    {
        $project = ResearchProject::factory()->create();
        $ids = [$this->paper($project)->id, $this->paper($project)->id, $this->paper($project)->id];
        $actions = app(IndependentResearchActions::class);
        $run = $actions->start($project, 'analyzing', $ids);
        $inputs = [];
        $this->fakeAnalysis($inputs);
        $orchestrator = app(AgentOrchestrator::class);
        $orchestrator->run($run);
        $active = $project->runs()->blocking()->sole();
        $cancel = route('projects.ai.cancel', [$project, $run]);
        $this->actingAs($project->user)->post($cancel)->assertSessionHasNoErrors();
        $orchestrator->run($active);
        $this->assertSame('cancelled', $active->fresh()->status);
        $this->assertSame([$ids[0]], app(ProjectResearchResults::class)->forProject($project)['analysesByPaper']->keys()->all());
        $this->assertFalse($project->runs()->blocking()->exists());
        $this->assertDatabaseCount('research_runs', 2);
        $newBatch = $actions->start($project, 'analyzing', $ids);
        $this->post($cancel)->assertSessionHasErrors('ai');
        $this->assertSame('pending', $newBatch->fresh()->status);
        Http::assertSentCount(1);
    }

    public function test_planner_runs_alone_and_does_not_start_discovery_or_another_agent(): void
    {
        $project = ResearchProject::factory()->create(['status' => 'draft']);
        $output = ['research_question' => 'Pertanyaan riset', 'research_objectives' => ['Tujuan'], 'main_keywords' => ['AI'], 'alternative_keywords' => [], 'search_queries' => ['AI pendidikan'], 'inclusion_criteria' => [], 'exclusion_criteria' => [], 'recommended_paper_count' => 1, 'planning_notes' => 'Rencana mandiri.'];
        Http::fake([OllamaService::ENDPOINT => Http::response(GatewayFixture::chat(json_encode($output)))]);
        $run = app(IndependentResearchActions::class)->start($project, 'planning');
        Queue::fake();

        app(AgentOrchestrator::class)->run($run);
        app(AgentOrchestrator::class)->run($run->fresh());

        $this->assertSame('completed', $run->fresh()->status);
        $this->assertEquals($output, $run->fresh()->research_plan);
        $this->assertSame(['planner'], $run->steps()->pluck('agent_name')->all());
        $this->assertSame('draft', $project->fresh()->status);
        $this->assertDatabaseCount('research_runs', 1);
        $this->assertDatabaseCount('paper_analyses', 0);
        Http::assertSentCount(1);
        Queue::assertNothingPushed();
    }

    public function test_gap_action_can_use_a_raw_source_without_automatically_running_analysis_or_synthesis(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'offline']);
        $paper = $this->paper($project);
        $chunk = $project->documents()->where('paper_id', $paper->id)->firstOrFail()->chunks()->firstOrFail();
        $output = ['gaps' => [['gap_title' => 'Kandidat langsung dari sumber', 'gap_category' => 'methodological', 'gap_description' => 'Perlu pengujian lanjutan.', 'supporting_paper_ids' => [$paper->id], 'evidence_references' => [['paper_id' => $paper->id, 'chunk_id' => $chunk->id, 'quote' => $chunk->content]], 'rationale' => 'Berdasarkan isi artikel.', 'proposed_research_question' => 'Bagaimana pengaruhnya?', 'suggested_methodology' => null, 'limitations' => 'Satu artikel.', 'review_status' => 'needs_human_review']]];
        Http::fake([OllamaService::ENDPOINT => Http::response(GatewayFixture::chat(json_encode($output)))]);
        $run = app(IndependentResearchActions::class)->start($project, 'identifying_gaps', [$paper->id]);
        $this->assertSame('raw_source', $run->workflow_state['input']['analyzing']['analyses'][0]['source_kind']);
        Queue::fake();

        app(AgentOrchestrator::class)->run($run);

        $this->assertSame('completed', $run->fresh()->status);
        $this->assertDatabaseHas('research_gaps', ['run_id' => $run->id, 'title' => 'Kandidat langsung dari sumber']);
        $this->assertSame(['research-gap'], $run->steps()->pluck('agent_name')->all());
        $this->assertDatabaseCount('paper_analyses', 0);
        $this->assertDatabaseCount('claims', 0);
        Http::assertSentCount(1);
        Queue::assertNothingPushed();
    }

    public function test_failure_keeps_previous_results_and_manual_retry_creates_a_new_run_using_current_sources(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'offline', 'status' => 'draft']);
        $paper = $this->paper($project);
        $oldRun = $project->runs()->create(['status' => 'completed']);
        $old = $project->analyses()->create(['run_id' => $oldRun->id, 'paper_id' => $paper->id, 'analysis_model' => 'old-model', 'evidence_level' => 'abstract_only', 'structured_analysis' => ['paper_id' => $paper->id, 'main_findings' => 'Hasil berhasil sebelumnya.']]);
        $fail = true;
        $inputs = [];
        $this->fakeAnalysis($inputs, function () use (&$fail): bool {
            return $fail;
        });
        $run = app(IndependentResearchActions::class)->start($project, 'analyzing', [$paper->id]);
        Queue::fake();
        app(AgentOrchestrator::class)->run($run);

        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame($old->id, app(ProjectResearchResults::class)->forProject($project)['analysesByPaper']->get($paper->id)->id);
        $this->assertSame('draft', $project->fresh()->status);
        $this->assertDatabaseCount('paper_analyses', 1);
        Queue::assertNothingPushed();
        $paper->update(['abstract' => 'Sumber terbaru setelah perbaikan manual.']);
        $project->documents()->where('paper_id', $paper->id)->firstOrFail()->chunks()->update(['content' => 'Isi PDF terbaru setelah perbaikan manual.']);
        $project->update(['research_question' => 'Pertanyaan riset terbaru']);
        $fail = false;
        $this->actingAs($project->user)->post(route('projects.ai.retry', [$project, $run]))->assertSessionHasNoErrors();
        $retry = $project->runs()->latest('id')->firstOrFail();
        $this->assertNotSame($run->id, $retry->id);
        $this->assertSame('Pertanyaan riset terbaru', $retry->workflow_state['project_snapshot']['research_question']);
        Queue::fake();
        app(AgentOrchestrator::class)->run($retry);
        $this->assertSame('completed', $retry->fresh()->status);
        $this->assertSame('Isi PDF terbaru setelah perbaikan manual.', $inputs[array_key_last($inputs)]['chunks'][0]['content']);
        $this->assertArrayNotHasKey('abstract', $inputs[array_key_last($inputs)]['paper']);
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame('Hasil berhasil sebelumnya.', $old->fresh()->structured_analysis['main_findings']);
        Queue::assertNothingPushed();
    }

    public function test_cancellation_while_the_model_is_working_prevents_result_persistence(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'offline']);
        $paper = $this->paper($project);
        $run = app(IndependentResearchActions::class)->start($project, 'analyzing', [$paper->id]);
        $inputs = [];
        $this->fakeAnalysis($inputs, function () use ($run): bool {
            $run->update(['status' => 'cancelled']);

            return false;
        });
        Queue::fake();

        app(AgentOrchestrator::class)->run($run);

        $this->assertSame('cancelled', $run->fresh()->status);
        $this->assertDatabaseCount('paper_analyses', 0);
        $this->assertSame(['cancelled'], $run->steps()->pluck('status')->all());
        Http::assertSentCount(1);
        Queue::assertNothingPushed();
    }

    public function test_long_pdf_batch_continuations_dispatch_only_the_same_requested_action(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'offline']);
        $paper = $this->paper($project, null);
        $document = Document::query()->create(['project_id' => $project->id, 'paper_id' => $paper->id, 'original_filename' => 'long.pdf', 'storage_path' => 'testing/long.pdf', 'mime_type' => 'application/pdf', 'file_size' => 100, 'file_hash' => hash('sha256', 'long-independent'), 'extraction_status' => 'indexed']);
        for ($index = 0; $index < 13; $index++) {
            $document->chunks()->create(['chunk_index' => $index, 'page_number' => $index + 1, 'content' => 'Bukti pada halaman '.($index + 1).'.']);
        }
        $inputs = [];
        $this->fakeAnalysis($inputs);
        $run = app(IndependentResearchActions::class)->start($project, 'analyzing', [$paper->id]);
        for ($turn = 0; $turn < 5; $turn++) {
            Queue::fake();
            app(AgentOrchestrator::class)->run($run->fresh());
            if ($run->fresh()->status === 'completed') {
                Queue::assertNothingPushed();
                break;
            }
            $this->assertSame('analyzing', $run->fresh()->status, (string) ($run->fresh()->workflow_state['error'] ?? ''));
            Queue::assertPushed(RunResearchWorkflow::class, fn (RunResearchWorkflow $job): bool => $job->runId === $run->id);
            Queue::assertPushed(RunResearchWorkflow::class, 1);
        }
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertSame(['extract', 'extract', 'aggregate'], array_column($inputs, 'mode'));
        $this->assertDatabaseCount('research_runs', 1);
        $this->assertDatabaseCount('paper_analyses', 1);
        $this->assertDatabaseCount('claims', 0);
        $this->assertDatabaseCount('research_gaps', 0);
    }

    public function test_literature_review_uses_saved_analyses_across_runs_and_exports_the_same_cited_draft(): void
    {
        $project = ResearchProject::factory()->create();
        $owner = $this->actingAs($project->user);
        $store = route('projects.ai.store', $project);
        $owner->post($store, ['action' => 'reviewing'])->assertSessionHasErrors('ai');
        $this->paper($project, null)->update(['title' => 'Sumber mentah']);
        $ids = [];
        foreach (range(1, 5) as $index) {
            $paper = $this->paper($project);
            $paper->update(['title' => 'Publikasi '.$index]);
            $analysisRun = $project->runs()->create(['status' => 'completed', 'workflow_state' => ['execution_mode' => 'independent', 'action' => 'analyzing', 'paper_ids' => [$paper->id]]]);
            $document = $project->documents()->where('paper_id', $paper->id)->firstOrFail();
            $chunk = $document->chunks()->firstOrFail();
            $referenceEntry = 'Author, R. P. (2024). Contoh entri bibliografi.';
            $chunk->update(['content' => $chunk->content.' '.$referenceEntry]);
            $project->analyses()->create(['run_id' => $analysisRun->id, 'paper_id' => $paper->id, 'evidence_level' => 'full_text', 'analysis_model' => 'test',
                'structured_analysis' => ['main_findings' => 'Temuan '.$index, 'evidence_references' => [
                    ['paper_id' => $paper->id, 'chunk_id' => $chunk->id, 'quote' => 'Bukti isi artikel lengkap yang dapat diperiksa.'],
                    ['paper_id' => $paper->id, 'chunk_id' => $chunk->id, 'quote' => $referenceEntry],
                    ['paper_id' => $paper->id, 'chunk_id' => $chunk->id, 'quote' => 'Kutipan fiktif untuk pengujian'],
                ]]]);
            $ids[] = $paper->id;
        }
        $owner->post($store, ['action' => 'reviewing'])->assertRedirect(route('projects.show', $project).'#project-review');
        $review = $project->runs()->latest('id')->firstOrFail();
        $this->assertSame($ids, $review->workflow_state['paper_ids']);
        $owner->post($store, ['action' => 'reviewing'])->assertSessionHasErrors('ai');
        Http::fake([OllamaService::ENDPOINT => function (Request $request) {
            $nodes = json_decode($request['messages'][1]['content'], true)['data']['sources'];
            $evidence = array_merge(...array_column($nodes, 'sources'));
            $statement = ['text' => 'Perbandingan berdasarkan sumber.', 'sources' => $evidence];

            return Http::response(GatewayFixture::chat(json_encode(['answer' => [$statement], 'synthesis' => [$statement, ['text' => 'Perbandingan tanpa sumber kedua', 'sources' => [$evidence[0]]]], 'gaps' => []])));
        }]);
        app(AgentOrchestrator::class)->run($review);
        Http::assertSentCount(3);
        $review->refresh();
        $this->assertSame('completed', $review->status, data_get($review->workflow_state, 'error', ''));
        $url = route('projects.reviews.show', [$project, $review]);
        $owner->get(route('dashboard'))->assertOk()->assertSee($url);
        $evidenceUrl = route('projects.evidence', [$project, $chunk, 'review' => $review->id]);
        $owner->get($evidenceUrl.'&citation=5')->assertOk()->assertSee($url.'#review-evidence-5');
        $owner->get($evidenceUrl.'&citation=1')->assertOk()->assertDontSee('Kembali ke kutipan draf');
        $owner->get(route('projects.show', $project))->assertOk()->assertSee($url);
        $owner->get($url)->assertOk()->assertSee('5 dari 6')->assertSee('Publikasi 5')->assertSee('Temuan 1')->assertSee('[B5]')
            ->assertSee('Lihat cuplikan PDF')->assertDontSee('Kutipan fiktif')->assertDontSee('Contoh entri bibliografi')->assertDontSee('Sumber mentah')->assertDontSee('Perbandingan tanpa sumber kedua');
        $owner->get($url.'/markdown')->assertOk()->assertSee('Temuan 5')->assertSee('[B1]')->assertDontSee('Kutipan fiktif');
        $this->assertStringStartsWith('%PDF', $owner->get($url.'/pdf')->assertOk()->getContent());
        $this->assertStringStartsWith('PK', $owner->get($url.'/docx')->assertOk()->getContent());
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $foreign = ResearchProject::factory()->create();
        $this->actingAs($foreign->user)->get(route('projects.reviews.show', [$foreign, $review, 'pdf']))->assertNotFound();
    }

    private function paper(ResearchProject $project, ?string $abstract = 'Bukti abstrak yang dapat diperiksa.'): Paper
    {
        $paper = Paper::query()->create(['title' => 'Artikel sumber', 'abstract' => $abstract]);
        $project->papers()->attach($paper->id, ['is_selected' => false]);
        if (trim((string) $abstract) !== '') {
            $document = $project->documents()->create(['paper_id' => $paper->id, 'original_filename' => 'artikel.pdf', 'storage_path' => 'testing/'.$paper->id.'.pdf', 'mime_type' => 'application/pdf', 'file_size' => 100, 'file_hash' => hash('sha256', 'full-text-'.$paper->id), 'extraction_status' => 'indexed']);
            $document->chunks()->create(['chunk_index' => 0, 'page_number' => 1, 'content' => 'Bukti isi artikel lengkap yang dapat diperiksa.']);
        }

        return $paper;
    }

    /** @param list<array<string, mixed>> $inputs */
    private function fakeAnalysis(array &$inputs, ?\Closure $beforeResponse = null): void
    {
        Http::fake([OllamaService::ENDPOINT => function (Request $request) use (&$inputs, $beforeResponse) {
            $input = json_decode($request['messages'][1]['content'], true, 512, JSON_THROW_ON_ERROR)['data'];
            $inputs[] = $input;
            if ($beforeResponse !== null && $beforeResponse()) {
                return Http::response(['error' => 'Unavailable'], 503);
            }
            $references = [];
            if (($input['mode'] ?? '') === 'aggregate') {
                foreach ($input['parts'] as $part) {
                    array_push($references, ...array_map(fn (array $reference): array => array_intersect_key($reference, array_flip(['paper_id', 'chunk_id', 'quote'])), $part['evidence_references']));
                }
            } elseif ($input['chunks'] !== []) {
                foreach ($input['chunks'] as $chunk) {
                    $references[] = ['paper_id' => $input['paper']['id'], 'chunk_id' => $chunk['id'], 'quote' => $chunk['content']];
                }
            } else {
                $references[] = ['paper_id' => $input['paper']['id'], 'chunk_id' => null, 'quote' => $input['paper']['abstract']];
            }
            $output = ['title' => $input['paper']['title'], 'research_objective' => null, 'methodology' => null, 'research_design' => null, 'sample' => null, 'variables' => null, 'main_findings' => 'Temuan yang diminta pengguna.', 'limitations' => null, 'recommendations' => null, 'article_synthesis' => null, 'research_gaps' => [], 'evidence_references' => $references, 'source_access_level' => $input['source_access_level'], 'analysis_status' => 'supported'];

            return Http::response(GatewayFixture::chat(json_encode($output, JSON_THROW_ON_ERROR)));
        }]);
    }
}
