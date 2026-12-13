<?php

namespace Tests\Feature;

use App\Http\Controllers\ResearchActionController;
use App\Jobs\RunResearchWorkflow;
use App\Models\AgentStep;
use App\Models\Paper;
use App\Models\PaperAnalysis;
use App\Models\ResearchGap;
use App\Models\ResearchProject;
use App\Models\ResearchRun;
use App\Services\AI\AgentOrchestrator;
use App\Services\AI\OllamaService;
use App\Services\AI\ProjectResearchResults;
use App\Services\AI\WorkflowStateManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class IndependentResearchResultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_blocking_scope_preserves_legacy_failures_and_only_locks_active_independent_actions(): void
    {
        $project = ResearchProject::factory()->create();
        $foreign = ResearchProject::factory()->create();
        $this->independentRun($foreign, 'analyzing', 'pending');
        foreach (['pending', 'planning', 'analyzing', 'synthesizing', 'identifying_gaps', 'verifying', 'failed', 'completed', 'cancelled'] as $status) {
            $run = $this->independentRun($project, 'analyzing', $status);
            $this->assertSame(! in_array($status, ['failed', 'completed', 'cancelled'], true), $project->runs()->blocking()->exists(), $status);
            $run->delete();
        }
        foreach (['pending', 'failed', 'awaiting_approval', 'completed', 'cancelled'] as $status) {
            $run = $project->runs()->create(['status' => $status]);
            $this->assertSame(! in_array($status, ['completed', 'cancelled'], true), $project->runs()->blocking()->exists(), 'legacy '.$status);
            $run->delete();
        }
    }

    public function test_independent_actions_keep_each_owned_papers_last_successful_analysis(): void
    {
        $project = ResearchProject::factory()->create();
        $first = $this->paper($project, 'Artikel pertama');
        $second = $this->paper($project, 'Artikel kedua');
        $foreign = $this->paper(ResearchProject::factory()->create(), 'Artikel asing');
        $legacy = $project->runs()->create(['status' => 'completed']);
        $this->analysis($project, $first, $legacy, 'Lama pertama');
        $secondAnalysis = $this->analysis($project, $second, $legacy, 'Lama kedua');
        $run = $this->independentRun($project, 'analyzing', 'completed', [$first->id]);
        $firstAnalysis = $this->analysis($project, $first, $run, 'Baru pertama');
        $this->analysis($project, $foreign, $run, 'Tidak boleh tampil');
        $planning = $this->independentRun($project, 'planning', 'completed', [$first->id, $second->id]);
        $failed = $this->independentRun($project, 'analyzing', 'failed', [$second->id]);
        $this->analysis($project, $second, $failed, 'Hasil parsial gagal');

        $results = app(ProjectResearchResults::class)->forProject($project);

        $this->assertSame([$first->id => $firstAnalysis->id, $second->id => $secondAnalysis->id], $results['analysesByPaper']->map->id->all());
        $this->assertSame($planning->id, $results['latestActions']->get('planning')->id);
        $this->assertSame($run->id, $results['latestActions']->get('analyzing')->id);
        $this->assertSame($planning->id, $results['actionRuns']->get('planning:0')->id);
        $this->assertSame($run->id, $results['actionRuns']->get('analyzing:'.$first->id)->id);
        $this->assertSame($failed->id, $results['actionRuns']->get('analyzing:'.$second->id)->id);
        $this->assertFalse($results['analysesByPaper']->has($foreign->id));
    }

    public function test_new_legacy_run_hides_older_results_and_orphan_analyses(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project, 'Artikel');
        $independent = $this->independentRun($project, 'analyzing', 'completed', [$paper->id]);
        $this->analysis($project, $paper, $independent, 'Hasil sebelum alur baru');
        $this->analysis($project, $paper, null, 'Hasil tanpa run');
        $project->runs()->create(['status' => 'pending']);

        $results = app(ProjectResearchResults::class)->forProject($project);

        $this->assertTrue($results['analysesByPaper']->isEmpty());
        $this->assertTrue($results['latestActions']->isEmpty());
        $this->assertTrue($results['actionRuns']->isEmpty());
    }

    public function test_gaps_keep_last_successful_action_until_another_gap_action_succeeds(): void
    {
        $project = ResearchProject::factory()->create();
        $run = $this->independentRun($project, 'identifying_gaps', 'completed');
        $gap = $this->gap($project, $run, 'Kandidat berhasil');
        $this->independentRun($project, 'planning', 'completed');
        $failed = $this->independentRun($project, 'identifying_gaps', 'failed');
        $this->gap($project, $failed, 'Kandidat parsial');

        $results = app(ProjectResearchResults::class)->forProject($project);
        $this->assertSame([$gap->id], $results['gaps']->modelKeys());
        $this->assertSame($run->id, $results['latestActions']->get('identifying_gaps')->id);
        $this->assertSame($failed->id, $results['actionRuns']->get('identifying_gaps:0')->id);

        $this->independentRun($project, 'identifying_gaps', 'completed');
        $this->assertTrue(app(ProjectResearchResults::class)->forProject($project)['gaps']->isEmpty());
    }

    public function test_failed_independent_action_allows_edit_but_legacy_failure_still_blocks_it(): void
    {
        $project = ResearchProject::factory()->create();
        $this->independentRun($project, 'planning', 'failed');
        $input = $project->only(['title', 'topic', 'research_question', 'research_mode', 'language', 'target_papers']);
        $input['title'] = 'Judul setelah tindakan gagal';

        $this->actingAs($project->user)->put(route('projects.update', $project), $input)->assertSessionHasNoErrors();
        $this->assertSame($input['title'], $project->fresh()->title);
        $project->runs()->create(['status' => 'failed']);
        $input['title'] = 'Perubahan yang harus ditolak';
        $this->put(route('projects.update', $project), $input)->assertSessionHasErrors('workflow');
        $this->assertNotSame($input['title'], $project->fresh()->title);
    }

    public function test_cancellation_does_not_lose_an_older_blocking_run_behind_a_completed_independent_action(): void
    {
        $project = ResearchProject::factory()->create();
        $legacy = $project->runs()->create(['status' => 'failed']);
        $independent = $this->independentRun($project, 'planning', 'completed');

        app(WorkflowStateManager::class)->cancel($project);

        $this->assertSame('cancelled', $legacy->fresh()->status);
        $this->assertSame('completed', $independent->fresh()->status);
        $this->assertFalse($project->runs()->blocking()->exists());
    }

    public function test_cancellation_between_step_creation_and_action_start_never_calls_ai_or_restores_the_action(): void
    {
        $project = ResearchProject::factory()->create();
        $run = $this->independentRun($project, 'planning', 'pending');
        $this->actingAs($project->user);
        $this->mock(OllamaService::class)->shouldNotReceive('structuredChat');
        $event = 'eloquent.created: '.AgentStep::class;
        Event::listen($event, function (AgentStep $step) use ($project, $run): void {
            if ($step->run_id === $run->id) {
                app(ResearchActionController::class)->cancel($project, $run);
            }
        });
        try {
            app(AgentOrchestrator::class)->run($run);
        } finally {
            Event::forget($event);
        }

        $this->assertSame('cancelled', $run->fresh()->status);
        $this->assertNull($run->fresh()->research_plan);
        $this->assertSame('cancelled', $run->steps()->firstOrFail()->status);
        $this->assertDatabaseCount('paper_analyses', 0);
    }

    public function test_failed_job_callback_preserves_a_terminal_status_committed_after_its_initial_read(): void
    {
        $project = ResearchProject::factory()->create();
        foreach (['cancelled', 'completed'] as $terminal) {
            $run = $this->independentRun($project, 'planning', 'pending');
            $raced = false;
            $event = 'eloquent.retrieved: '.ResearchRun::class;
            Event::listen($event, function (ResearchRun $observed) use ($run, $terminal, &$raced): void {
                if (! $raced && $observed->id === $run->id) {
                    $raced = true;
                    ResearchRun::query()->whereKey($run->id)->update(['status' => $terminal, 'finished_at' => now()]);
                }
            });
            try {
                (new RunResearchWorkflow($run->id))->failed(new \RuntimeException('Worker berhenti'));
            } finally {
                Event::forget($event);
            }

            $this->assertTrue($raced);
            $this->assertSame($terminal, $run->fresh()->status);
            $this->assertArrayNotHasKey('error', $run->fresh()->workflow_state);
        }
    }

    private function independentRun(ResearchProject $project, string $action, string $status, array $paperIds = []): ResearchRun
    {
        return $project->runs()->create(['status' => $status, 'current_stage' => $action, 'workflow_state' => ['execution_mode' => 'independent', 'action' => $action, 'paper_ids' => $paperIds]]);
    }

    private function paper(ResearchProject $project, string $title): Paper
    {
        $paper = Paper::query()->create(['title' => $title]);
        $project->papers()->attach($paper->id);

        return $paper;
    }

    private function analysis(ResearchProject $project, Paper $paper, ?ResearchRun $run, string $finding): PaperAnalysis
    {
        return $project->analyses()->create(['paper_id' => $paper->id, 'run_id' => $run?->id, 'structured_analysis' => ['main_findings' => $finding], 'evidence_level' => 'abstract_only', 'analysis_model' => 'test']);
    }

    private function gap(ResearchProject $project, ResearchRun $run, string $title): ResearchGap
    {
        return $project->gaps()->create(['run_id' => $run->id, 'title' => $title, 'category' => 'methodological', 'description' => 'Perlu ditinjau']);
    }
}
