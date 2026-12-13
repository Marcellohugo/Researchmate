<?php

namespace Tests\Feature;

use App\Jobs\PruneVectorIndex;
use App\Models\Document;
use App\Models\Paper;
use App\Models\PaperAnalysis;
use App\Models\ResearchProject;
use App\Models\ResearchRun;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LiteratureDeletionTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();
        Http::preventStrayRequests();
    }

    public function test_selected_articles_remove_only_owned_sources_and_invalidate_dependent_results(): void
    {
        $project = ResearchProject::factory()->create();
        $other = ResearchProject::factory()->create();
        $shared = $this->paper($project, 'Artikel bersama');
        $metadata = $this->paper($project, 'Artikel tanpa PDF');
        $keeper = $this->paper($project, 'Artikel dipertahankan');
        $other->papers()->attach($shared->id);
        $first = $this->document($project, $shared, 'sumber-lama');
        $second = $this->document($project, $shared, 'sumber-baru');
        $keptDocument = $this->document($project, $keeper, 'dipertahankan');
        $foreignDocument = $this->document($other, $shared, 'milik-lain');
        $removedChunk = $second->chunks()->firstOrFail();
        $keptChunk = $keptDocument->chunks()->firstOrFail();
        $run = $project->runs()->create(['status' => 'completed']);
        $foreignRun = $other->runs()->create(['status' => 'completed']);
        foreach ([$shared, $metadata, $keeper] as $paper) {
            $this->analysis($project, $paper, $run);
        }
        $foreignAnalysis = $this->analysis($other, $shared, $foreignRun);
        $claim = $project->claims()->create(['run_id' => $run->id, 'claim_text' => 'Klaim beberapa sumber', 'verification_status' => 'supported']);
        $removedEvidence = $claim->evidence()->create(['paper_id' => $shared->id, 'document_id' => $second->id, 'chunk_id' => $removedChunk->id, 'evidence_text' => 'Kutipan terhapus', 'support_type' => 'full_text']);
        $keptEvidence = $claim->evidence()->create(['paper_id' => $keeper->id, 'document_id' => $keptDocument->id, 'chunk_id' => $keptChunk->id, 'evidence_text' => 'Kutipan tetap tersedia', 'support_type' => 'full_text']);
        $metadataClaim = $project->claims()->create(['run_id' => $run->id, 'claim_text' => 'Klaim abstrak historis', 'verification_status' => 'supported']);
        $metadataEvidence = $metadataClaim->evidence()->create(['paper_id' => $metadata->id, 'evidence_text' => 'Bukti abstrak', 'support_type' => 'abstract_only']);
        $foreignClaim = $other->claims()->create(['run_id' => $foreignRun->id, 'claim_text' => 'Klaim proyek lain', 'verification_status' => 'supported']);
        $foreignEvidence = $foreignClaim->evidence()->create(['paper_id' => $shared->id, 'document_id' => $foreignDocument->id, 'chunk_id' => $foreignDocument->chunks()->firstOrFail()->id, 'evidence_text' => 'Bukti proyek lain', 'support_type' => 'full_text']);
        $affectedGaps = collect([
            ['paper_ids' => [$shared->id]],
            ['references' => [['paper_id' => $metadata->id]]],
            ['references' => [['chunk_id' => $removedChunk->id]]],
            ['references' => [['document_id' => $first->id]]],
        ])->map(fn (array $evidence) => $project->gaps()->create(['run_id' => $run->id, 'title' => 'Celah bergantung sumber terhapus', 'category' => 'methodological', 'description' => 'Kandidat historis.', 'supporting_evidence' => $evidence]));
        $keptGap = $project->gaps()->create(['run_id' => $run->id, 'title' => 'Celah sumber tersisa', 'category' => 'methodological', 'description' => 'Tetap tersimpan.', 'supporting_evidence' => ['paper_ids' => [$keeper->id]], 'review_status' => 'supported']);
        $foreignGap = $other->gaps()->create(['run_id' => $foreignRun->id, 'title' => 'Celah proyek lain', 'category' => 'methodological', 'description' => 'Tetap tersimpan.', 'supporting_evidence' => ['paper_ids' => [$shared->id]], 'review_status' => 'supported']);
        $messages = collect([
            ['paper_id' => $shared->id, 'document_id' => $second->id, 'chunk_id' => $removedChunk->id],
            ['paper_id' => $metadata->id],
            ['document_id' => $first->id],
            ['chunk_id' => $removedChunk->id],
        ])->map(fn (array $reference) => $project->messages()->create(['role' => 'assistant', 'content' => 'Jawaban lama.', 'status' => 'completed', 'evidence_status' => 'supported', 'source_references' => [$reference]]));

        $this->actingAs($project->user)->delete(route('projects.literature.destroy', $project), ['paper_ids' => [$shared->id, $metadata->id]])
            ->assertSessionHasNoErrors()->assertRedirect(route('projects.show', $project).'#project-literature');

        $this->assertSame([$keeper->id], $project->papers()->pluck('papers.id')->all());
        $this->assertSame([$keptDocument->id], $project->documents()->pluck('id')->all());
        $this->assertSame([$keeper->id], $project->analyses()->pluck('paper_id')->all());
        foreach ([$first, $second] as $document) {
            $this->assertModelMissing($document);
            $this->assertDatabaseMissing('paper_chunks', ['document_id' => $document->id]);
            Storage::disk('local')->assertMissing($document->storage_path);
            Queue::assertPushed(PruneVectorIndex::class, fn (PruneVectorIndex $job) => $job->projectId === $project->id && $job->documentId === $document->id);
        }
        Queue::assertPushed(PruneVectorIndex::class, 2);
        $this->assertModelExists($shared);
        $this->assertModelExists($metadata);
        $this->assertSame([$shared->id], $other->papers()->pluck('papers.id')->all());
        $this->assertModelExists($foreignDocument);
        $this->assertModelExists($foreignAnalysis);
        $this->assertModelExists($foreignEvidence);
        Storage::disk('local')->assertExists($keptDocument->storage_path);
        Storage::disk('local')->assertExists($foreignDocument->storage_path);
        $this->assertSame('needs_human_review', $claim->fresh()->verification_status);
        $this->assertSame('needs_human_review', $metadataClaim->fresh()->verification_status);
        $this->assertModelMissing($removedEvidence);
        $this->assertModelMissing($metadataEvidence);
        $this->assertModelExists($keptEvidence);
        $this->assertSame('supported', $foreignClaim->fresh()->verification_status);
        foreach ($affectedGaps as $gap) {
            $this->assertModelMissing($gap);
        }
        $this->assertSame('needs_human_review', $keptGap->fresh()->review_status);
        $this->assertSame('supported', $foreignGap->fresh()->review_status);
        foreach ($messages as $message) {
            $this->assertSame('needs_human_review', $message->fresh()->evidence_status);
        }
        $this->assertDatabaseHas('project_history', ['project_id' => $project->id, 'user_id' => $project->user_id, 'action' => 'literature_removed']);
        Http::assertNothingSent();
    }

    public function test_foreign_users_and_mixed_unowned_ids_cannot_partially_delete_a_collection(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project, 'Sumber sendiri');
        $document = $this->document($project, $paper, 'tetap-ada');
        $foreign = $this->paper(ResearchProject::factory()->create(), 'Sumber pengguna lain');
        $unattached = Paper::create(['title' => 'Tidak berada di koleksi']);
        $url = route('projects.literature.destroy', $project);
        $this->actingAs(User::factory()->create())->delete($url, ['paper_ids' => [$paper->id]])->assertForbidden();

        foreach ([$foreign->id, $unattached->id, 999999] as $invalidId) {
            $this->actingAs($project->user)->delete($url, ['paper_ids' => [$paper->id, $invalidId]])->assertNotFound();
            $this->assertSame([$paper->id], $project->papers()->pluck('papers.id')->all());
            $this->assertModelExists($document);
            Storage::disk('local')->assertExists($document->storage_path);
        }
        $this->assertDatabaseCount('project_history', 0);
        Queue::assertNothingPushed();
    }

    public function test_delete_requires_a_bounded_distinct_list_of_integer_ids(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project, 'Artikel valid');
        $this->actingAs($project->user);
        foreach ([[], ['paper_ids' => []], ['paper_ids' => 'invalid'], ['paper_ids' => range(1, 21)]] as $payload) {
            $this->delete(route('projects.literature.destroy', $project), $payload)->assertSessionHasErrors('paper_ids');
        }
        $this->delete(route('projects.literature.destroy', $project), ['paper_ids' => [$paper->id, $paper->id]])->assertSessionHasErrors('paper_ids.0');
        $this->delete(route('projects.literature.destroy', $project), ['paper_ids' => ['not-an-id']])->assertSessionHasErrors('paper_ids.0');
        $this->assertSame([$paper->id], $project->papers()->pluck('papers.id')->all());
        Queue::assertNothingPushed();
    }

    public function test_active_ai_locks_the_collection_on_the_server(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project, 'Sumber sedang dipakai');
        $document = $this->document($project, $paper, 'sumber-aktif');
        $project->runs()->create(['status' => 'analyzing', 'workflow_state' => ['execution_mode' => 'independent', 'action' => 'analyzing', 'paper_ids' => [$paper->id]]]);

        $this->actingAs($project->user)->delete(route('projects.literature.destroy', $project), ['paper_ids' => [$paper->id]])->assertSessionHasErrors('workflow');

        $this->assertSame([$paper->id], $project->papers()->pluck('papers.id')->all());
        $this->assertModelExists($document);
        Storage::disk('local')->assertExists($document->storage_path);
        $this->assertDatabaseCount('project_history', 0);
        Queue::assertNothingPushed();
    }

    private function paper(ResearchProject $project, string $title): Paper
    {
        $paper = Paper::create(['title' => $title]);
        $project->papers()->attach($paper->id);

        return $paper;
    }

    private function document(ResearchProject $project, Paper $paper, string $name): Document
    {
        $bytes = '%PDF-'.$name;
        $path = 'projects/'.$project->id.'/documents/'.$name.'.pdf';
        Storage::disk('local')->put($path, $bytes);
        $document = $project->documents()->create(['paper_id' => $paper->id, 'original_filename' => $name.'.pdf', 'storage_path' => $path, 'mime_type' => 'application/pdf', 'file_size' => strlen($bytes), 'file_hash' => hash('sha256', $bytes), 'extraction_status' => 'indexed']);
        $document->chunks()->create(['chunk_index' => 0, 'page_number' => 1, 'content' => 'Teks sumber '.$name]);

        return $document;
    }

    private function analysis(ResearchProject $project, Paper $paper, ResearchRun $run): PaperAnalysis
    {
        return $project->analyses()->create(['paper_id' => $paper->id, 'run_id' => $run->id, 'structured_analysis' => ['main_findings' => 'Temuan historis.'], 'evidence_level' => 'full_text', 'analysis_model' => 'test']);
    }
}
