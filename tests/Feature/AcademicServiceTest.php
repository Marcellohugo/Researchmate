<?php

namespace Tests\Feature;

use App\Models\ResearchProject;
use App\Services\Academic\CrossrefService;
use App\Services\Academic\OpenAlexService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Memeriksa AcademicServiceTest melalui kondisi awal, aksi yang dijalankan, serta assertion hasil dan efek samping. */
class AcademicServiceTest extends TestCase
{
    use RefreshDatabase;

    // Skenario: OpenAlex menormalisasi respons, memakai cache, dan tidak menggandakan metadata saat disimpan ulang.
    public function test_openalex_normalizes_real_response_caches_and_deduplicates_metadata(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake(['api.openalex.org/*' => Http::response(['results' => [['id' => 'https://openalex.org/W123', 'title' => 'Artikel fixture respons API', 'doi' => 'https://doi.org/10.1234/TEST', 'publication_year' => 2024, 'authorships' => [['author' => ['display_name' => 'Penulis Fixture']]], 'abstract_inverted_index' => ['Argumen' => [0], 'kritis' => [1]], 'primary_location' => ['source' => ['display_name' => 'Jurnal Fixture']]]]])]);
        $service = app(OpenAlexService::class);
        $records = $service->search('AI students', 2020, 2025, 5);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame('10.1234/test', $records[0]['doi']);
        $this->assertSame('Argumen kritis', $records[0]['abstract']);
        $project = ResearchProject::factory()->create(['research_mode' => 'online']);
        $service->save($project, $records);
        $service->save($project, $service->search('AI students', 2020, 2025, 5));
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertDatabaseCount('papers', 1);
        $this->assertDatabaseCount('project_papers', 1);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['filter'] === 'from_publication_date:2020-01-01,to_publication_date:2025-12-31');
    }

    // Skenario: Kegagalan OpenAlex terlihat pada formulir dan tidak membuat artikel.
    public function test_openalex_failure_is_visible_and_does_not_create_papers(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake(['api.openalex.org/*' => Http::response([], 429)]);
        $project = ResearchProject::factory()->create(['research_mode' => 'online']);
        $this->actingAs($project->user)->post(route('projects.literature.search', $project), ['query' => 'AI'])->assertSessionHasErrors('query');
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertDatabaseCount('papers', 0);
    }

    // Skenario: Mode offline tidak mengirim permintaan ke API akademik.
    public function test_offline_search_controller_never_calls_academic_api(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::preventStrayRequests();
        $project = ResearchProject::factory()->create();
        $this->actingAs($project->user)->post(route('projects.literature.search', $project), ['query' => 'AI'])->assertSessionHasErrors('query');
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        Http::assertNothingSent();
    }

    // Skenario: Crossref memakai host tetap dan DOI yang dinormalisasi serta divalidasi.
    public function test_crossref_uses_fixed_host_and_checks_returned_doi(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake(['api.crossref.org/*' => Http::response(['message' => ['DOI' => '10.1234/test', 'title' => ['Judul fixture']]])]);
        $result = app(CrossrefService::class)->metadata('https://doi.org/10.1234/TEST');
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame('10.1234/test', $result['DOI']);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.crossref.org/works/10.1234%2Ftest');
        $this->assertNull(OpenAlexService::normalizeDoi('https://evil.example/metadata'));
        $this->assertNull(OpenAlexService::normalizeDoi("10.1234/test\ninvalid"));
    }

    // Skenario: Token OpenAlex hanya dikirim di header Authorization, bukan URL.
    public function test_openalex_key_is_sent_only_in_authorization_header(): void
    {
        config(['ai.openalex_key' => 'fixture-key']);
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake(['api.openalex.org/*' => Http::response(['results' => []])]);
        app(OpenAlexService::class)->search('AI');
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer fixture-key') && ! str_contains($request->url(), 'fixture-key'));
    }

    // Skenario: Pencarian berulang menjaga kapasitas proyek dan mengembalikan artikel yang sudah ada.
    public function test_repeated_search_respects_project_capacity_and_returns_existing_papers(): void
    {
        config(['ai.max_papers' => 2]);
        $project = ResearchProject::factory()->create(['research_mode' => 'online', 'target_papers' => 2]);
        $service = app(OpenAlexService::class);
        $record = fn ($id) => ['title' => 'Artikel '.$id, 'doi' => '10.1234/'.$id, 'metadata_source' => 'openalex'];
        $first = $service->save($project, [$record(1)]);
        $second = $service->save($project, [$record(2), $record(3)]);
        $again = $service->save($project, [$record(1), $record(4)]);

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertCount(1, $second);
        $this->assertSame($first, $again);
        $this->assertDatabaseCount('project_papers', 2);
        $this->assertDatabaseCount('papers', 2);
    }
}
