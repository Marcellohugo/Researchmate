<?php

namespace Tests\Feature;

use App\Models\Paper;
use App\Models\ResearchProject;
use App\Services\AI\OllamaService;
use App\Services\Documents\RetrievalService;
use App\Services\Documents\VectorSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BibliographyRetrievalTest extends TestCase
{
    use RefreshDatabase;

    public function test_substantive_questions_skip_reference_lists_and_preserve_mixed_chunks_in_rank_order(): void
    {
        $project = ResearchProject::factory()->create();
        $title = 'Persepsi mahasiswa terhadap pembelajaran digital';
        $paper = Paper::query()->create(['title' => $title, 'authors' => ['Penulis Uji']]);
        $project->papers()->attach($paper);
        $project->documents()->create(['paper_id' => $paper->id, 'original_filename' => 'source.pdf',
            'storage_path' => 'private/source.pdf', 'mime_type' => 'application/pdf', 'file_size' => 100,
            'file_hash' => hash('sha256', 'source'), 'extraction_status' => 'indexed']);
        $list = "Ali, M. (2020). Learning. doi: 10.1000/a\n"
            ."Chan, P. (2021). ChatGPT references.J. Educ. doi: 10.1000/b\n"
            .'Lee, K. (2024). Reading. https://doi.org/10.1000/c';
        $chunks = [
            ['chunk_id' => 1, 'content' => $list],
            ['chunk_id' => 2, 'content' => 'We found that participants reported greater confidence.'],
            ['chunk_id' => 3, 'content' => "The authors declare no AI was used in writing this work.\nReferences\n".$list],
            ['chunk_id' => 4, 'content' => 'Future studies should include performance measures. 7 REFERENCES [1] '.$list],
        ];
        config(['ai.retrieval_limit' => 3]);
        $this->mock(OllamaService::class)->shouldReceive('generateEmbedding')->times(4)->andReturn([1.0, 0.0, 0.0]);
        $this->mock(VectorSearchService::class)->shouldReceive('search')->times(4)->andReturn($chunks);
        $retrieval = app(RetrievalService::class);

        foreach (['Apa hasilnya?', "Apa hasilnya menurut $title?"] as $question) {
            $this->assertSame([2, 3, 4], array_column($retrieval->retrieve($project, $question), 'chunk_id'));
        }
        foreach (['Tampilkan daftar pustaka.', "Which references appear in $title?"] as $question) {
            $this->assertContains(1, array_column($retrieval->retrieve($project, $question), 'chunk_id'));
        }
    }
}
