<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Models\User;
use App\Services\Academic\OpenAlexFullTextService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OpenAlexBrowserTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->partialMock(OpenAlexFullTextService::class)->shouldReceive('availableRecords')->andReturnUsing(fn ($records) => $records);
    }

    public function test_search_only_shows_public_pdf_results_and_owned_project_choices(): void
    {
        Queue::fake();
        $project = ResearchProject::factory()->create(['research_mode' => 'online']);
        $foreign = ResearchProject::factory()->create(['research_mode' => 'online', 'title' => 'Proyek rahasia lain']);
        Http::fake(['api.openalex.org/works*' => Http::response(['results' => [
            $this->record(),
            ['id' => 'https://openalex.org/W2', 'title' => 'Metadata tanpa isi'],
            $this->record('W3', 'http://127.0.0.1/private.pdf'),
        ]])]);

        $response = $this->actingAs($project->user)->get(route('openalex.index', ['query' => 'critical thinking', 'project' => $project->id]))
            ->assertOk()->assertSeeText('Jurnal dengan PDF asli')->assertSeeText('Baca PDF')
            ->assertDontSeeText('Metadata tanpa isi')->assertDontSeeText($foreign->title);
        $this->assertCount(1, $response->viewData('records'));
        $this->assertSame('https://publisher.example/open.pdf', $response->viewData('records')[0]['pdf_url']);
        Http::assertSent(fn ($request) => str_contains($request['filter'], 'open_access.is_oa:true') && str_contains($request['filter'], 'has_content.pdf:true'));
        $this->assertDatabaseCount('papers', 0);
        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('project_papers', 0);
        $this->assertDatabaseCount('research_runs', 0);
        Queue::assertNothingPushed();
        $html = new \DOMDocument;
        @$html->loadHTML($response->getContent());
        $xpath = new \DOMXPath($html);
        $this->assertSame(1, $xpath->query('//button[@type="button" and contains(@*[name()="x-on:click"], "pdfPreview") and not(ancestor::form)]')->length);
        $this->assertSame(1, $xpath->query('//form[@method="POST" and @action="'.route('openalex.store').'"]//input[@name="work_id" and @value="W1"]')->length);
        $this->get(route('openalex.index', ['query' => 'critical thinking', 'project' => $project->id]))->assertOk();
        $this->assertDatabaseCount('papers', 0);
        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('project_papers', 0);
        Queue::assertNothingPushed();
    }

    public function test_import_refetches_trusted_work_and_queues_its_pdf_for_the_owned_project(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'online']);
        Http::fake(['api.openalex.org/works/W1' => Http::response($this->record())]);
        $this->mock(OpenAlexFullTextService::class)->shouldReceive('enqueue')->once()->withArgs(fn ($owner, $paper) => $owner->is($project) && $paper->pdf_url === 'https://publisher.example/open.pdf')->andReturn(new Document);

        $response = $this->actingAs($project->user)->post(route('openalex.store'), [
            'project_id' => $project->id, 'work_id' => 'W1', 'pdf_url' => 'http://127.0.0.1/override.pdf',
        ])->assertSessionHasNoErrors();
        $paper = $project->papers()->firstOrFail();
        $response->assertRedirect(route('projects.literature.show', [$project, $paper]));
        $this->assertSame('https://publisher.example/open.pdf', $paper->pdf_url);
        $this->assertDatabaseCount('papers', 1);
        $this->assertDatabaseCount('project_papers', 1);
    }

    public function test_search_and_import_cannot_access_other_users_projects_or_offline_projects(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'online']);
        $this->actingAs(User::factory()->create())->get(route('openalex.index', ['project' => $project->id]))->assertForbidden();
        $this->post(route('openalex.store'), ['project_id' => $project->id, 'work_id' => 'W1'])->assertForbidden();
        $offline = ResearchProject::factory()->create();
        $this->actingAs($offline->user)->post(route('openalex.store'), ['project_id' => $offline->id, 'work_id' => 'W1'])->assertSessionHasErrors('project_id');
        Http::assertNothingSent();
    }

    public function test_active_project_rejects_import_before_contacting_openalex(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'online']);
        $project->runs()->create(['status' => 'analyzing']);
        $this->actingAs($project->user)->post(route('openalex.store'), ['project_id' => $project->id, 'work_id' => 'W1'])->assertSessionHasErrors('project_id');
        Http::assertNothingSent();
        $this->assertDatabaseCount('papers', 0);
    }

    public function test_existing_openalex_article_can_prepare_a_pdf_without_creating_another_paper(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'online']);
        $paper = Paper::query()->create(['title' => 'Jurnal lama', 'openalex_id' => 'https://openalex.org/W1']);
        $project->papers()->attach($paper->id);
        Http::fake(['api.openalex.org/works/W1' => Http::response($this->record())]);
        $this->mock(OpenAlexFullTextService::class)->shouldReceive('enqueue')->once()->withArgs(fn ($owner, $item) => $owner->is($project) && $item->is($paper))->andReturn(new Document);

        $this->actingAs($project->user)->from(route('projects.literature.show', [$project, $paper]))
            ->post(route('projects.literature.pdf', [$project, $paper]))->assertSessionHasNoErrors();
        $this->assertSame('https://publisher.example/open.pdf', $paper->fresh()->pdf_url);
        $this->assertDatabaseCount('papers', 1);
        $this->actingAs(User::factory()->create())->post(route('projects.literature.pdf', [$project, $paper]))->assertForbidden();
    }

    public function test_download_placeholder_never_embeds_a_missing_pdf_or_exposes_storage_path(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'online']);
        $paper = Paper::query()->create(['title' => 'Jurnal sedang diambil', 'openalex_id' => 'https://openalex.org/W1']);
        $project->papers()->attach($paper->id);
        $document = $project->documents()->create(['paper_id' => $paper->id, 'original_filename' => 'artikel.pdf', 'storage_path' => 'missing/secret.pdf', 'file_hash' => hash('sha256', 'pending-download'), 'file_size' => 0, 'mime_type' => 'application/pdf', 'extraction_status' => 'downloading']);

        $response = $this->actingAs($project->user)->get(route('projects.literature.show', [$project, $paper]))->assertOk()
            ->assertSeeText('PDF sedang diambil dan disiapkan.')->assertDontSee($document->storage_path)->assertDontSee('<iframe', false);
        $response->assertViewHas('documentAvailable', false)->assertSee('refreshStatus()', false);
        $this->assertSame([], $response->viewData('fullTextPaperIds'));
    }

    private function record(string $id = 'W1', string $pdf = 'https://publisher.example/open.pdf'): array
    {
        return ['id' => 'https://openalex.org/'.$id, 'title' => 'Jurnal dengan PDF asli', 'publication_year' => 2025,
            'primary_location' => ['landing_page_url' => 'https://publisher.example/article', 'source' => ['display_name' => 'Jurnal terbuka']],
            'best_oa_location' => ['is_oa' => true, 'pdf_url' => $pdf],
        ];
    }
}
