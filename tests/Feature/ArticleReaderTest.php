<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class ArticleReaderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    public function test_article_reader_uses_project_metadata_and_shows_abstract_without_claiming_a_pdf_exists(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project);
        $project->papers()->updateExistingPivot($paper->id, ['metadata_overrides' => ['title' => 'Judul yang ditinjau proyek', 'authors' => ['Penulis Tinjauan'], 'publication_year' => 2025, 'source_url' => 'https://journal.example/reviewed']]);

        $response = $this->actingAs($project->user)->get(route('projects.literature.show', [$project, $paper]))
            ->assertOk()->assertSeeText('Judul yang ditinjau proyek')->assertSeeText('Penulis Tinjauan')->assertSeeText('2025')
            ->assertSeeText('Abstrak artikel asli.')->assertSeeText('PDF belum tersedia dalam proyek ini.')
            ->assertSeeText('Buka publikasi asli untuk membaca artikel lengkap sesuai akses yang tersedia.')
            ->assertSee('href="https://journal.example/reviewed"', false)
            ->assertDontSee('href="https://journal.example/original"', false);

        $this->assertNull($response->viewData('document'));
        $this->assertSame('Judul artikel asli', $paper->fresh()->title);
        $html = $this->xpath($response->getContent());
        $this->assertSame(1, $html->query('//details[@id="article-abstract" and not(@open)]/summary[normalize-space(.)="Abstrak"]')->length);
        $this->assertSame(0, $html->query('//iframe')->length);
        $this->assertSame(1, $html->query('//a[@href="'.route('projects.show', $project).'#source-paper-'.$paper->id.'"]')->length);
        $this->assertSame(1, $html->query('//a[@href="https://journal.example/reviewed" and @target="_blank" and @rel="noopener noreferrer"]')->length);
        Http::assertNothingSent();
    }

    public function test_reader_embeds_only_the_latest_pdf_from_its_project_even_when_another_project_uses_the_same_article(): void
    {
        $project = ResearchProject::factory()->create();
        $other = ResearchProject::factory()->create();
        $paper = $this->paper($project);
        $other->papers()->attach($paper->id);
        $this->document($project, $paper, 'own-old.pdf');
        $document = $this->document($project, $paper, 'own-current.pdf');
        $foreign = $this->document($other, $paper, 'foreign-private.pdf');

        $response = $this->actingAs($project->user)->get(route('projects.literature.show', [$project, $paper]))
            ->assertOk()->assertSeeText('own-current.pdf')->assertDontSeeText('own-old.pdf')->assertDontSeeText('foreign-private.pdf')
            ->assertDontSee($document->storage_path)->assertDontSee($foreign->storage_path);

        $this->assertSame($document->id, $response->viewData('document')->id);
        $xpath = $this->xpath($response->getContent());
        $this->assertSame(1, $xpath->query('//iframe[@src="'.route('projects.documents.show', [$project, $document]).'"]')->length);
        $this->assertSame(1, $xpath->query('//iframe')->length);
        $this->assertSame(0, $xpath->query('//iframe[@src="'.route('projects.documents.show', [$other, $foreign]).'"]')->length);
    }

    #[DataProvider('publicationUrls')]
    public function test_doi_link_is_not_duplicated_when_the_publication_url_is_the_same_doi(?string $sourceUrl, bool $hasSeparateDoi): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project);
        $paper->update(['doi' => '10.1234/example', 'source_url' => $sourceUrl]);

        $response = $this->actingAs($project->user)->get(route('projects.literature.show', [$project, $paper]))->assertOk();
        $xpath = $this->xpath($response->getContent());
        $this->assertSame($hasSeparateDoi ? 1 : 0, $xpath->query('//a[normalize-space(.)="Buka DOI"]')->length);
        $this->assertSame($sourceUrl ? 1 : 0, $xpath->query('//a[contains(normalize-space(.), "Baca publikasi asli")]')->length);
        Http::assertNothingSent();
    }

    public static function publicationUrls(): array
    {
        return [
            'same DOI' => ['https://doi.org/10.1234/example', false],
            'encoded DOI' => ['https://doi.org/10.1234%2Fexample', false],
            'legacy resolver and case' => ['http://dx.doi.org/10.1234/EXAMPLE', false],
            'different publication URL' => ['https://publisher.example/article', true],
            'DOI without source URL' => [null, true],
        ];
    }

    public function test_another_projects_pdf_does_not_make_the_current_article_appear_to_have_a_pdf(): void
    {
        $project = ResearchProject::factory()->create();
        $other = ResearchProject::factory()->create();
        $paper = $this->paper($project);
        $other->papers()->attach($paper->id);
        $foreign = $this->document($other, $paper, 'foreign-only.pdf');

        $response = $this->actingAs($project->user)->get(route('projects.literature.show', [$project, $paper]))
            ->assertOk()->assertSeeText('PDF belum tersedia dalam proyek ini.')->assertDontSeeText($foreign->original_filename);

        $this->assertNull($response->viewData('document'));
        $this->assertSame(0, $this->xpath($response->getContent())->query('//iframe')->length);
    }

    public function test_article_reader_requires_project_ownership_and_article_membership(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project);
        $other = ResearchProject::factory()->create(['user_id' => $project->user_id]);
        $foreign = $this->paper($other);

        $this->actingAs(User::factory()->create())->get(route('projects.literature.show', [$project, $paper]))->assertForbidden();
        $this->actingAs($project->user)->get(route('projects.literature.show', [$project, $foreign]))->assertNotFound();
        $this->get(route('projects.literature.show', [$other, $paper]))->assertNotFound();
    }

    public function test_private_pdf_is_streamed_inline_with_its_original_bytes_and_access_checks(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project);
        $document = $this->document($project, $paper, 'sumber.pdf');
        $expected = Storage::disk('local')->get($document->storage_path);

        $response = $this->actingAs($project->user)->get(route('projects.documents.show', [$project, $document]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $disposition = $response->headers->get('Content-Disposition');
        $this->assertIsString($disposition);
        $this->assertStringStartsWith('inline;', $disposition);
        $this->assertSame($expected, $response->streamedContent());

        $this->actingAs(User::factory()->create())->get(route('projects.documents.show', [$project, $document]))->assertForbidden();
        $other = ResearchProject::factory()->create(['user_id' => $project->user_id]);
        $this->actingAs($project->user)->get(route('projects.documents.show', [$other, $document]))->assertNotFound();
        Storage::disk('local')->delete($document->storage_path);
        $this->get(route('projects.documents.show', [$project, $document]))->assertNotFound();
    }

    #[DataProvider('unsafeSourceUrls')]
    public function test_legacy_unsafe_source_urls_are_never_publication_links(string $sourceUrl): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project);
        $paper->update(['source_url' => $sourceUrl]);

        $response = $this->actingAs($project->user)->get(route('projects.literature.show', [$project, $paper]))
            ->assertOk()->assertSeeText('Metadata belum mencantumkan tautan publikasi asli.')
            ->assertDontSeeText('Baca publikasi asli');

        $this->assertNull($response->viewData('sourceUrl'));
        foreach ($this->xpath($response->getContent())->query('//a[@href]') as $anchor) {
            $this->assertInstanceOf(\DOMElement::class, $anchor);
            $this->assertNotSame($sourceUrl, $anchor->getAttribute('href'));
        }
    }

    public function test_absent_article_content_is_reported_without_a_fabricated_reader(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project);
        $paper->update(['abstract' => null, 'source_url' => null]);

        $this->actingAs($project->user)->get(route('projects.literature.show', [$project, $paper]))
            ->assertOk()->assertSeeText('PDF belum tersedia dalam proyek ini.')
            ->assertSeeText('Metadata belum mencantumkan tautan publikasi asli.')
            ->assertSeeText('Abstrak belum tersedia dari sumber artikel.');
    }

    /** @return array<string, array{string}> */
    public static function unsafeSourceUrls(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'data' => ['data:text/html,<script>alert(1)</script>'],
            'credentials' => ['https://user:private@journal.example/article'],
            'protocol relative' => ['//journal.example/article'],
            'file' => ['file:///private/article.pdf'],
        ];
    }

    private function paper(ResearchProject $project): Paper
    {
        $paper = Paper::query()->create(['title' => 'Judul artikel asli', 'abstract' => 'Abstrak artikel asli.', 'authors' => ['Penulis Asli'], 'publication_year' => 2024, 'source_url' => 'https://journal.example/original']);
        $project->papers()->attach($paper->id);

        return $paper;
    }

    private function document(ResearchProject $project, Paper $paper, string $filename): Document
    {
        $bytes = PdfFixture::make($filename);
        $path = 'projects/'.$project->id.'/documents/'.$filename;
        Storage::disk('local')->put($path, $bytes);

        return Document::query()->create(['project_id' => $project->id, 'paper_id' => $paper->id, 'original_filename' => $filename, 'storage_path' => $path, 'mime_type' => 'application/pdf', 'file_size' => strlen($bytes), 'file_hash' => hash('sha256', $bytes), 'extraction_status' => 'indexed']);
    }

    private function xpath(string $content): \DOMXPath
    {
        $html = new \DOMDocument;
        @$html->loadHTML('<?xml encoding="utf-8" ?>'.$content);

        return new \DOMXPath($html);
    }
}
