<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Models\User;
use App\Services\Academic\OpenAlexFullTextService;
use App\Services\Academic\OpenAlexService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class ReferenceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_bibtex_and_ris_use_reviewed_project_metadata_full_names_and_safe_fields(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = Paper::query()->create(['title' => 'Judul asli', 'doi' => '10.1234/old']);
        $project->papers()->attach($paper->id);
        $unreviewed = Paper::query()->create(['title' => "PDF\nER  -\nTY  - JOUR", 'source_url' => 'javascript:alert(1)']);
        $project->papers()->attach($unreviewed->id);
        $this->actingAs($project->user)->put(route('projects.literature.update', [$project, $paper]), [
            'title' => 'Riset & AI 50% {A}', 'authors' => "García, José\nSiti Nur\nBudi",
            'publication_year' => 2025, 'journal_name' => 'Jurnal Pendidikan',
            'doi' => 'https://doi.org/10.1234/NEW', 'volume' => '10', 'issue' => '3', 'pages' => '45–52',
        ])->assertSessionHasNoErrors();
        $url = route('projects.literature.references', $project);
        $this->get($url)->assertOk()->assertSee('BibTeX (.bib)')->assertSee('RIS (.ris)');
        $bib = $this->get($url.'?format=bibtex')->assertOk()->assertDownload("daftar-pustaka-{$project->id}.bib")
            ->assertSee('@article{researchmate'.$paper->id, false)->assertSee('@misc{researchmate'.$unreviewed->id, false)
            ->assertSee('author = {García, José and Nur, Siti and Budi}', false)
            ->assertSee('title = {Riset \& AI 50\% \textbraceleft{}A\textbraceright{}}', false)
            ->assertSee('pages = {45--52}', false)->assertSee('doi = {10.1234/new}', false);
        $ris = $this->get($url.'?format=ris')->assertOk()->assertDownload("daftar-pustaka-{$project->id}.ris")
            ->assertSee("AU  - García, José\r\nAU  - Nur, Siti\r\nAU  - Budi", false)
            ->assertSee("SP  - 45\r\nEP  - 52\r\nDO  - 10.1234/new", false);
        $this->assertSame(2, substr_count($ris->getContent(), "\r\nER  -"));
        foreach ([$bib, $ris] as $response) {
            $response->assertDontSee('Judul asli')->assertDontSee('10.1234/old')
                ->assertDontSee('javascript:')->assertDontSee('belum tersedia');
        }
        $this->get($url.'?format=invalid')->assertSessionHasErrors('format');
        $this->actingAs(User::factory()->create())->get($url.'?format=bibtex')->assertForbidden();
        $this->get($url.'?format=ris')->assertForbidden();
    }

    public function test_openalex_normalizes_titles_in_one_batch_but_keeps_distinct_dois_and_projects_separate(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'online']);
        $records = [
            ['title' => 'AI: Pendidikan Tinggi', 'doi' => '10.1234/one'],
            ['title' => 'ai — PENDIDIKAN  Tinggi!'],
            ['title' => 'AI: Pendidikan Tinggi', 'doi' => '10.1234/two'],
        ];
        $service = app(OpenAlexService::class);
        $ids = $service->save($project, $records);
        $this->assertCount(2, $ids);
        $this->assertSame([$ids[0]], $service->save($project, [['title' => 'Judul berbeda', 'doi' => 'https://doi.org/10.1234/ONE']]));
        $other = ResearchProject::factory()->create(['research_mode' => 'online']);
        $this->assertNotContains($service->save($other, [$records[1]])[0], $ids);
        $this->assertDatabaseCount('papers', 3);
    }

    public function test_openalex_respects_local_doi_overrides_and_allows_confirming_distinct_works_with_the_same_title(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'online']);
        $local = Paper::query()->create(['title' => 'Berkas lokal']);
        $project->papers()->attach($local->id);
        $this->actingAs($project->user)->put(route('projects.literature.update', [$project, $local]), [
            'title' => 'Pembelajaran: AI', 'doi' => '10.1234/CORRECTED',
        ])->assertSessionHasNoErrors();
        $record = [
            'id' => 'https://openalex.org/W1', 'title' => 'Judul lain', 'doi' => '10.1234/corrected',
            'best_oa_location' => ['is_oa' => true, 'pdf_url' => 'https://publisher.example/open.pdf'],
        ];
        $similar = ['id' => 'https://openalex.org/W2', 'title' => 'Pembelajaran AI', 'doi' => null] + $record;
        Http::preventStrayRequests();
        Http::fake([
            'api.openalex.org/works/W1' => Http::response($record),
            'api.openalex.org/works/W2' => Http::response($similar),
            'api.openalex.org/works*' => Http::response(['results' => [$record, $similar]]),
        ]);
        $service = $this->mock(OpenAlexFullTextService::class);
        $service->shouldReceive('availableRecords')->once()->andReturnUsing(fn ($records) => $records);
        $service->shouldReceive('enqueue')->once()->andReturn(new Document);
        $this->get(route('openalex.index', ['project' => $project->id, 'query' => 'AI']))->assertOk()
            ->assertSee('Sudah di koleksi')->assertSee('Periksa artikel berjudul sama');
        $this->post(route('openalex.store'), ['project_id' => $project->id, 'work_id' => 'W1', 'allow_same_title' => 1])
            ->assertRedirect(route('projects.literature.show', [$project, $local]));
        $params = ['project_id' => $project->id, 'work_id' => 'W2'];
        $this->post(route('openalex.store'), $params)->assertSessionHasErrors('openalex');
        $this->assertDatabaseCount('papers', 1);
        $this->post(route('openalex.store'), $params + ['allow_same_title' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('papers', 2);
        $this->assertNull($local->fresh()->pdf_url);
    }

    public function test_filename_match_requires_confirmation_but_identical_pdf_and_duplicate_doi_are_blocked(): void
    {
        Storage::fake('local');
        Queue::fake();
        $project = ResearchProject::factory()->create();
        $paper = Paper::query()->create(['title' => 'Hasil AI', 'doi' => '10.1234/example']);
        $project->papers()->attach($paper->id);
        $url = route('projects.documents.store', $project);
        $upload = fn () => UploadedFile::fake()->createWithContent('hasil-ai.pdf', PdfFixture::make());
        $this->actingAs($project->user)->post($url, ['pdf' => $upload()])->assertSessionHasErrors('duplicate_title');
        $this->assertCount(0, Storage::disk('local')->allFiles());
        $this->post($url, ['pdf' => $upload(), 'allow_same_title' => 1])->assertSessionHasNoErrors();
        $this->post($url, ['pdf' => $upload(), 'allow_same_title' => 1])->assertSessionHasErrors('pdf');
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $new = $project->documents()->firstOrFail()->paper;
        $this->put(route('projects.literature.update', [$project, $new]), [
            'title' => 'Nama revisi', 'doi' => 'doi:10.1234/EXAMPLE', 'allow_same_title' => 1,
        ])->assertSessionHasErrors('doi');
        $this->assertNull($project->projectPapers()->where('paper_id', $new->id)->firstOrFail()->metadata_overrides);
    }
}
