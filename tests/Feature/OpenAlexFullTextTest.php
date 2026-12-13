<?php

namespace Tests\Feature;

use App\Jobs\FetchOpenAlexPdf;
use App\Jobs\ProcessDocument;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Services\Academic\OpenAlexFullTextService;
use Illuminate\Bus\UniqueLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class OpenAlexFullTextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();
        Http::preventStrayRequests();
    }

    public function test_availability_probe_requires_public_pdf_headers_and_caches_outcomes_without_storing_data(): void
    {
        config(['ai.max_pdf_mb' => 1]);
        Http::fake([
            'https://publisher.example/ready.pdf' => Http::response('', 200, ['Content-Type' => 'application/pdf; charset=binary', 'Content-Length' => '500']),
            'https://publisher.example/dead.pdf' => Http::response('', 404),
            'https://publisher.example/login' => Http::response('', 200, ['Content-Type' => 'text/html']),
            'https://publisher.example/huge.pdf' => Http::response('', 200, ['Content-Type' => 'application/pdf', 'Content-Length' => '1048577']),
        ]);
        $service = $this->service();
        foreach (['ready.pdf' => true, 'dead.pdf' => false, 'login' => false, 'huge.pdf' => false] as $path => $expected) {
            $url = 'https://publisher.example/'.$path;
            $this->assertSame($expected, $service->isAvailable($url));
            $this->assertSame($expected, $service->isAvailable($url));
        }
        $this->assertFalse($service->isAvailable('https://private.example/paper.pdf'));
        $records = [['title' => 'PDF siap', 'pdf_url' => 'https://publisher.example/ready.pdf'], ['title' => 'Tautan mati', 'pdf_url' => 'https://publisher.example/dead.pdf'], ['title' => 'Metadata saja']];
        $this->assertSame([$records[0]], $service->availableRecords($records));
        Http::assertSentCount(4);
        Http::assertNotSent(fn ($request) => $request->method() !== 'HEAD');
        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        Queue::assertNothingPushed();
    }

    public function test_availability_probe_revalidates_redirects_and_limits_redirect_chains(): void
    {
        Http::fake([
            'https://publisher.example/start' => Http::response('', 302, ['Location' => '/final.pdf']),
            'https://publisher.example/final.pdf' => Http::response('', 200, ['Content-Type' => 'application/x-pdf']),
            'https://publisher.example/private' => Http::response('', 302, ['Location' => 'http://127.0.0.1/file.pdf']),
            'https://publisher.example/loop' => Http::response('', 302, ['Location' => '/loop']),
        ]);
        $service = $this->service();
        $this->assertTrue($service->isAvailable('https://publisher.example/start'));
        $this->assertFalse($service->isAvailable('https://publisher.example/private'));
        $this->assertFalse($service->isAvailable('https://publisher.example/loop'));
        Http::assertSentCount(6);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '127.0.0.1'));
    }

    public function test_public_pdf_download_is_private_idempotent_and_enters_existing_index_pipeline(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project);
        $service = $this->service();
        $document = $service->enqueue($project, $paper);
        $this->assertSame('downloading', $document->extraction_status);
        Storage::disk('local')->assertMissing($document->storage_path);
        $this->assertSame($document->id, $service->enqueue($project, $paper)->id);
        Queue::assertPushed(FetchOpenAlexPdf::class, 1);
        $pdf = PdfFixture::make('Isi PDF asli yang akan dianalisis.');
        Http::fake(['https://publisher.example/paper.pdf' => Http::response($pdf, 200, ['Content-Type' => 'application/pdf'])]);

        $service->fetch($document);

        $document->refresh();
        $this->assertSame('queued', $document->extraction_status);
        $this->assertSame(strlen($pdf), $document->file_size);
        $this->assertSame(hash('sha256', $pdf), $document->file_hash);
        $this->assertSame($pdf, Storage::disk('local')->get($document->storage_path));
        $this->assertStringStartsWith('projects/'.$project->id.'/documents/', $document->storage_path);
        Queue::assertPushed(ProcessDocument::class, fn ($job) => $job->documentId === $document->id);
        $service->fetch($document);
        Http::assertSentCount(1);
        Queue::assertPushed(ProcessDocument::class, 1);
    }

    public function test_redirects_are_revalidated_and_never_reach_private_or_authenticated_targets(): void
    {
        foreach (['http://127.0.0.1/private.pdf', 'http://169.254.169.254/latest', 'https://private.example/file.pdf', 'https://user:pass@publisher.example/private.pdf', 'https://content.openalex.org/works/W1.pdf'] as $target) {
            $project = ResearchProject::factory()->create();
            $paper = $this->paper($project);
            $service = $this->service();
            $document = $service->enqueue($project, $paper);
            Http::fake(['https://publisher.example/paper.pdf' => Http::response('', 302, ['Location' => $target])]);
            try {
                $service->fetch($document);
                $this->fail('Pengalihan tidak aman wajib ditolak.');
            } catch (RuntimeException) {
                $this->assertSame('failed', $document->fresh()->extraction_status);
                Storage::disk('local')->assertMissing($document->storage_path);
            }
        }
        Http::assertNotSent(fn ($request) => $request->url() !== 'https://publisher.example/paper.pdf');
        Queue::assertNotPushed(ProcessDocument::class);
    }

    public function test_relative_public_redirect_can_download_pdf_without_forwarding_credentials(): void
    {
        $project = ResearchProject::factory()->create();
        $service = $this->service();
        $document = $service->enqueue($project, $this->paper($project));
        Http::fake([
            'https://publisher.example/paper.pdf' => Http::response('Redirect response body must not become the PDF.', 302, ['Location' => '/download/paper.pdf']),
            'https://publisher.example/download/paper.pdf' => Http::response(PdfFixture::make(), 200, ['Content-Type' => 'application/pdf']),
        ]);
        $service->fetch($document);
        $this->assertSame('queued', $document->fresh()->extraction_status);
        Http::assertSent(fn ($request) => $request->url() === 'https://publisher.example/download/paper.pdf' && ! $request->hasHeader('Authorization') && ! $request->hasHeader('Cookie'));
    }

    public function test_non_pdf_oversize_and_repeated_redirects_fail_without_creating_a_readable_source(): void
    {
        config(['ai.max_pdf_mb' => 1]);
        foreach (['<html>Login required</html>', '%PDF-'.str_repeat('x', 1024 * 1024), null] as $content) {
            $project = ResearchProject::factory()->create();
            $service = $this->service();
            $document = $service->enqueue($project, $this->paper($project));
            Http::fake(['https://publisher.example/paper.pdf' => $content === null
                ? Http::response('', 302, ['Location' => '/paper.pdf'])
                : Http::response($content, 200, ['Content-Type' => 'application/pdf'])]);
            try {
                $service->fetch($document);
                $this->fail('Berkas bukan PDF atau melampaui batas harus ditolak.');
            } catch (RuntimeException) {
                $this->assertSame('failed', $document->fresh()->extraction_status);
                Storage::disk('local')->assertMissing($document->storage_path);
            }
        }
        Queue::assertNotPushed(ProcessDocument::class);
    }

    public function test_foreign_papers_active_projects_and_unsafe_stored_urls_are_rejected_before_queueing(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper(ResearchProject::factory()->create());
        $service = $this->service();
        try {
            $service->enqueue($project, $paper);
            $this->fail('Artikel proyek lain wajib ditolak.');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('documents', 0);
        }
        $paper = $this->paper($project, 'https://10.0.0.1/private.pdf');
        try {
            $service->enqueue($project, $paper);
            $this->fail('Alamat privat wajib ditolak.');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('documents', 0);
        }
        $paper->update(['pdf_url' => 'https://publisher.example/paper.pdf']);
        $project->runs()->create(['status' => 'analyzing']);
        $this->expectException(RuntimeException::class);
        try {
            $service->enqueue($project, $paper);
        } finally {
            Queue::assertNothingPushed();
        }
    }

    public function test_failed_missing_download_can_retry_but_a_valid_existing_document_is_never_overwritten(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project);
        $service = $this->service();
        $document = $service->enqueue($project, $paper);
        $document->update(['extraction_status' => 'failed', 'error_message' => 'Unduhan gagal.']);
        // Queue fake tidak menyelesaikan job dan melepas kunci seperti worker sebenarnya.
        (new UniqueLock(Cache::store()))->release(new FetchOpenAlexPdf($document->id));
        $this->assertSame($document->id, $service->enqueue($project, $paper)->id);
        $this->assertSame('downloading', $document->fresh()->extraction_status);
        $this->assertNull($document->fresh()->error_message);
        $document->refresh()->update(['extraction_status' => 'failed']);
        $original = PdfFixture::make('Sumber valid yang harus tetap disimpan.');
        Storage::disk('local')->put($document->storage_path, $original);
        $this->assertSame($document->id, $service->enqueue($project, $paper)->id);
        $this->assertSame('failed', $document->fresh()->extraction_status);
        $this->assertSame($original, Storage::disk('local')->get($document->storage_path));
        Http::assertNothingSent();
    }

    public function test_pdf_source_is_not_committed_if_an_ai_action_started_during_download(): void
    {
        $project = ResearchProject::factory()->create();
        $service = $this->service();
        $document = $service->enqueue($project, $this->paper($project));
        Http::fake(['https://publisher.example/paper.pdf' => function () use ($project) {
            $project->runs()->create(['status' => 'analyzing']);

            return Http::response(PdfFixture::make(), 200, ['Content-Type' => 'application/pdf']);
        }]);
        try {
            $service->fetch($document);
            $this->fail('Perubahan koleksi saat aksi AI berjalan wajib ditolak.');
        } catch (RuntimeException) {
            $this->assertSame('failed', $document->fresh()->extraction_status);
            Storage::disk('local')->assertMissing($document->storage_path);
            Queue::assertNotPushed(ProcessDocument::class);
        }
    }

    private function paper(ResearchProject $project, string $url = 'https://publisher.example/paper.pdf'): Paper
    {
        $paper = Paper::query()->create(['title' => 'Artikel akses terbuka', 'pdf_url' => $url, 'metadata_source' => 'openalex']);
        $project->papers()->attach($paper->id);

        return $paper;
    }

    private function service(): OpenAlexFullTextService
    {
        return new class extends OpenAlexFullTextService
        {
            protected function resolveHost(string $host): array
            {
                if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
                    return [$host];
                }

                return $host === 'private.example' ? ['10.0.0.1'] : ['93.184.216.34'];
            }
        };
    }
}
