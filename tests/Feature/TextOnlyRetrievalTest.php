<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Services\Documents\RetrievalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TextOnlyRetrievalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.text_index_only' => true, 'ai.retrieval_limit' => 2]);
        Http::preventStrayRequests();
    }

    public function test_local_text_retrieval_ranks_indexed_pages_in_project_only(): void
    {
        $project = ResearchProject::factory()->create();
        $this->document(ResearchProject::factory()->create(), 'Other project', ['critical thinking']);
        $this->document($project, 'Pending paper', ['critical thinking'], 'queued');
        $doc = $this->document($project, 'Learning methods', ['Critical review.', 'Critical thinking.', 'Thinking skills.']);
        $project->projectPapers()->where('paper_id', $doc->paper_id)->firstOrFail()
            ->update(['metadata_overrides' => ['title' => 'Updated title']]);
        $retrieval = app(RetrievalService::class);
        $hits = $retrieval->retrieve($project, 'Critical thinking?');

        $this->assertCount(2, $hits);
        $this->assertSame([$doc->id, $doc->id], array_column($hits, 'document_id'));
        $this->assertSame('Updated title', $hits[0]['title']);
        $this->assertSame(2, $hits[0]['page_number']);
        $this->assertSame('Critical thinking.', $hits[0]['content']);
        $this->assertGreaterThan($hits[1]['score'], $hits[0]['score']);
        $this->assertSame([], $retrieval->retrieve($project, 'Tidak ditemukan'));
        Http::assertNothingSent();
    }

    public function test_explicit_titles_limit_search_and_share_the_quote_budget(): void
    {
        $project = ResearchProject::factory()->create();
        $a = $this->document($project, 'Measuring critical thought in university', ['First case.', 'Second case.']);
        $b = $this->document($project, 'Analysis of academic study methods', ['Case control.']);
        $this->document($project, 'Irrelevant article', ['First case.']);
        $retrieval = app(RetrievalService::class);
        $one = $retrieval->retrieve($project, 'Case dalam Measuring critical thought in university');
        $this->assertSame([$a->id, $a->id], array_column($one, 'document_id'));
        $two = $retrieval->retrieve($project, 'Case dalam Measuring critical thought in university dan Analysis of academic study methods');
        $this->assertEqualsCanonicalizing([$a->id, $b->id], array_column($two, 'document_id'));
        Http::assertNothingSent();
    }

    /** @param list<string> $pages */
    private function document(ResearchProject $project, string $title, array $pages, string $status = 'indexed'): Document
    {
        $paper = Paper::create(['title' => $title]);
        $project->papers()->attach($paper);
        $document = $project->documents()->create([
            'paper_id' => $paper->id, 'original_filename' => 'test.pdf', 'storage_path' => $paper->id.'.pdf',
            'mime_type' => 'application/pdf', 'file_size' => 300, 'file_hash' => hash('sha256', $title), 'extraction_status' => $status,
        ]);
        foreach ($pages as $index => $page) {
            $document->chunks()->create(['chunk_index' => $index, 'page_number' => $index + 1, 'content' => $page]);
        }

        return $document;
    }
}
