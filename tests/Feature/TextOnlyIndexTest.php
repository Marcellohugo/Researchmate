<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\PruneVectorIndex;
use App\Models\ResearchProject;
use App\Services\Documents\EmbeddingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class TextOnlyIndexTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.text_index_only' => true, 'queue.default' => 'sync']);
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    public function test_upload_search_reindex_and_removal_work_without_embeddings_or_network(): void
    {
        $project = ResearchProject::factory()->create();
        $this->actingAs($project->user)->post(route('projects.documents.store', $project), [
            'pdf' => UploadedFile::fake()->createWithContent('riset.pdf', PdfFixture::make('Students practiced critical thinking.')),
        ])->assertSessionHasNoErrors();

        $document = $project->documents()->sole();
        $this->assertSame('indexed', $document->extraction_status);
        $this->assertSame(1, $document->page_count);
        $chunk = $document->chunks()->sole();
        $this->assertSame(1, $chunk->page_number);
        $this->assertNull($chunk->embedding);
        $this->assertNull($chunk->embedding_model);
        $this->assertNull($chunk->embedding_dimensions);

        $this->post(route('projects.chat.store', $project), [
            'question' => 'Cari kata critical thinking dalam PDF', 'localOnly' => true,
        ])->assertSessionHasNoErrors();
        $answer = $project->messages()->where('role', 'assistant')->sole();
        $this->assertSame($chunk->id, $answer->source_references[0]['chunk_id']);
        $this->get(route('projects.evidence', [$project, $chunk]))->assertOk()->assertSee('Students practiced critical thinking.');

        $this->post(route('projects.documents.reindex', [$project, $document]))->assertSessionHasNoErrors();
        $this->assertNotSame($chunk->id, $document->chunks()->sole()->id);
        $this->assertSame('needs_human_review', $answer->fresh()->evidence_status);
        $this->artisan('ai:reindex', ['project' => $project->id, '--force' => true])->assertSuccessful();
        $this->assertSame('indexed', $document->fresh()->extraction_status);
        $this->assertNull($document->chunks()->sole()->embedding);

        Queue::fake();
        $this->delete(route('projects.documents.destroy', [$project, $document]))->assertSessionHasNoErrors();
        Queue::assertNotPushed(PruneVectorIndex::class);
        $this->assertDatabaseMissing('paper_chunks', ['document_id' => $document->id]);
        Storage::disk('local')->assertMissing($document->storage_path);
        Http::assertNothingSent();
    }

    public function test_text_mode_keeps_project_and_chunk_limits_and_preserves_old_index_on_error(): void
    {
        config(['ai.max_papers' => 1]);
        $project = ResearchProject::factory()->create();
        $url = route('projects.documents.store', $project);
        $this->actingAs($project->user)->post($url, [
            'pdf' => UploadedFile::fake()->createWithContent('first.pdf', PdfFixture::make(str_repeat('Methods. ', 40))),
        ])->assertSessionHasNoErrors();
        $this->post($url, ['pdf' => UploadedFile::fake()->createWithContent('next.pdf', PdfFixture::make())])
            ->assertSessionHasErrors('pdf');
        $document = $project->documents()->sole();
        $chunk = $document->chunks()->sole();
        config(['ai.chunk_size' => 100, 'ai.chunk_overlap' => 10, 'ai.max_document_chunks' => 1]);
        try {
            app(EmbeddingService::class)->process($document);
            $this->fail('Batas jumlah potongan tidak diterapkan.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('batas aman', $exception->getMessage());
        }
        $this->assertSame($chunk->id, $document->chunks()->sole()->id);
        Http::assertNothingSent();
    }
}
