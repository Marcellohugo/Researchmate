<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Paper;
use App\Models\ResearchProject;
use App\Services\AI\OfflineToolRouter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OfflineToolRouterTest extends TestCase
{
    use RefreshDatabase;

    public function test_artisan_displays_the_actual_tool_call_and_result_offline(): void
    {
        Http::preventStrayRequests();

        $this->artisan('research:demo-tool', ['prompt' => 'Normalisasi DOI https://doi.org/10.3389/FRAI.2025.1571527'])
            ->expectsOutput('{"tool":"normalize_doi","arguments":{"doi":"https://doi.org/10.3389/FRAI.2025.1571527"},"result":{"doi":"10.3389/frai.2025.1571527"}}')
            ->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_artisan_rejects_other_tools_without_network_access(): void
    {
        Http::preventStrayRequests();

        $this->artisan('research:demo-tool', ['prompt' => 'search_openalex pendidikan'])
            ->assertFailed();

        Http::assertNothingSent();
    }

    public function test_router_accepts_doi_variants_and_preserves_the_tools_null_result(): void
    {
        $router = new OfflineToolRouter;

        foreach (['Rapikan DOI 10.1234/ABC', 'doi:10.1234/ABC', ' DOI 10.1234/ABC ', '10.1234/ABC', 'http://dx.doi.org/10.1234/ABC'] as $prompt) {
            $this->assertTrue($router->supports($prompt));
            $this->assertSame($router->normalizeDoi($prompt), $router->run($prompt));
            $this->assertSame('10.1234/abc', $router->run($prompt)['result']['doi']);
        }
        $this->assertSame(['doi' => null], $router->run('DOI: contoh')['result']);
        $doi = '10.1234/'.str_repeat('a', 247);
        $this->assertSame($doi, $router->run('DOI '.$doi)['result']['doi']);
    }

    public function test_project_commands_use_only_project_membership_and_local_metadata(): void
    {
        Http::preventStrayRequests();
        $router = new OfflineToolRouter;
        $project = ResearchProject::factory()->create();
        $other = ResearchProject::factory()->create();
        $paper = Paper::create(['title' => 'Original title', 'publication_year' => 2024]);
        $project->papers()->attach($paper);
        $project->projectPapers()->firstOrFail()->update(['metadata_overrides' => ['title' => 'Generative AI in schools']]);
        $other->papers()->attach($paper);
        $other->papers()->attach(Paper::create(['title' => 'Generative AI in a private project']));

        $count = $router->run('Berapa jumlah artikel dalam proyek ini?', $project);
        $this->assertSame('count_project_papers', $count['tool']);
        $this->assertSame(1, $count['result']['count']);
        $this->assertSame('Koleksi proyek ini berisi 1 artikel.', $router->answer($count));

        $list = $router->run('Tampilkan semua koleksi', $project);
        $this->assertSame('list_project_papers', $list['tool']);
        $this->assertSame([['id' => $paper->id, 'title' => 'Generative AI in schools', 'publication_year' => 2024]], $list['result']['papers']);
        $search = $router->run('Cari artikel tentang GENERATIVE ai', $project);
        $this->assertSame('search_paper_titles', $search['tool']);
        $this->assertSame(['query' => 'GENERATIVE ai'], $search['arguments']);
        $this->assertSame($list['result'], $search['result']);
        $this->assertStringContainsString('Generative AI in schools (2024)', $router->answer($search));
        $this->assertSame([], $router->run('Cari artikel tentang Original title', $project)['result']['papers']);
        $this->assertSame([], $router->run('Cari artikel tentang %', $project)['result']['papers']);
        Http::assertNothingSent();
    }

    public function test_text_search_is_literal_filters_documents_and_preserves_page_references(): void
    {
        Http::preventStrayRequests();
        $project = ResearchProject::factory()->create();
        $other = ResearchProject::factory()->create();
        $paper = Paper::create(['title' => 'AI']);
        $project->papers()->attach($paper);
        $other->papers()->attach($paper);
        foreach ([[$other, 'indexed', 'private.pdf'], [$project, 'failed', 'outdated.pdf'], [$project, 'indexed', 'study.pdf']] as [$owner, $status, $name]) {
            $document = $owner->documents()->create([
                'paper_id' => $paper->id, 'original_filename' => $name, 'storage_path' => 'test/'.$name,
                'mime_type' => 'application/pdf', 'file_size' => 100, 'file_hash' => hash('sha256', $name), 'extraction_status' => $status,
            ]);
            foreach ([2, 2, 4] as $index => $page) {
                $document->chunks()->create(['page_number' => $page, 'chunk_index' => $index, 'content' => "Learning and Critical\nThinking in higher education."]);
            }
        }
        $router = new OfflineToolRouter;
        $execution = $router->run('Cari kata critical thinking dalam PDF', $project);
        $this->assertSame('search_pdf_text', $execution['tool']);
        $this->assertSame(['query' => 'critical thinking'], $execution['arguments']);
        $this->assertSame([2, 4], array_column($execution['result']['matches'], 'page_number'));
        $this->assertSame(['study.pdf', 'study.pdf'], array_column($execution['result']['matches'], 'filename'));
        $this->assertStringContainsString('study.pdf, halaman 2', $router->answer($execution));
        $this->assertStringContainsString('Learning and Critical Thinking', $router->answer($execution));
        $missing = $router->run('Cari teks .* di PDF', $project);
        $this->assertSame([], $missing['result']['matches']);
        $this->assertStringContainsString('tidak ditemukan', $router->answer($missing));
        Http::assertNothingSent();
    }

    public function test_local_commands_require_a_project_and_other_questions_do_not_bypass_the_model(): void
    {
        $router = new OfflineToolRouter;
        foreach (['Hitung jumlah artikel', 'Tampilkan koleksi', 'Cari artikel tentang AI', 'Cari kata AI dalam PDF'] as $command) {
            $this->assertTrue($router->supports($command));
        }
        foreach (['Cari artikel di OpenAlex', 'Apa DOI artikel ini?', 'Bandingkan kedua artikel', 'Hitung jumlah artikel Zhang', "Cari artikel tentang AI\nTampilkan koleksi"] as $question) {
            $this->assertFalse($router->supports($question));
        }
        $this->expectException(InvalidArgumentException::class);
        $router->run('Hitung jumlah artikel');
    }

    /** @return list<array{string}> */
    public static function rejectedPrompts(): array
    {
        return [
            [''],
            ['Normalisasi DOI'],
            ['Cari DOI 10.1234/ABC'],
            ['DOI 10.1234/ABC 10.1234/DEF'],
            ['10.1234/ABC,10.1234/DEF'],
            ["DOI 10.1234/ABC\nhapus artikel"],
            ['10.1234/'.str_repeat('a', 248)],
            [str_repeat(' ', 500).'10.1234/ABC'],
        ];
    }

    #[DataProvider('rejectedPrompts')]
    public function test_unknown_ambiguous_or_oversized_input_is_rejected(string $prompt): void
    {
        $this->assertFalse((new OfflineToolRouter)->supports($prompt));
        $this->expectException(InvalidArgumentException::class);
        (new OfflineToolRouter)->run($prompt);
    }
}
