<?php

namespace Tests\Feature;

use App\Models\Paper;
use App\Models\PaperAnalysis;
use App\Models\ResearchProject;
use App\Services\AI\AgentContext;
use App\Services\AI\ArticleGrounding;
use App\Services\AI\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArticleGroundingTest extends TestCase
{
    use RefreshDatabase;

    public function test_quotes_cannot_truncate_numbers_or_use_unindexed_text_and_other_studies(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = Paper::create(['title' => 'Survey']);
        $analysis = $this->analysis($project, $paper, 'Smith reported that the final sample consisted of 320 university students. The score was 10.5 points.');
        $this->assertSame('Ambigu', ArticleGrounding::forProject($project, collect([$analysis]))->first()->structured_analysis['sample']);
        $chunk = $project->documents()->first()->chunks()->first();
        $run = $project->runs()->create(['status' => 'reviewing', 'workflow_state' => [
            'execution_mode' => 'independent', 'paper_ids' => [$paper->id],
        ]]);
        $refs = array_map(fn ($quote) => ['paper_id' => $paper->id, 'chunk_id' => $chunk->id, 'quote' => $quote],
            ['320 university students', '20 university students', 'The score was 10', str_repeat("\u{00a0}", 9)]);
        $context = new AgentContext($project, $run);
        $this->assertSame(['320 university students'], array_column(app(ToolRegistry::class)->verifyEvidence($context, $refs)['valid'], 'quote'));
        $project->documents()->update(['extraction_status' => 'queued']);
        $this->assertSame([], app(ToolRegistry::class)->verifyEvidence($context, $refs)['valid']);
    }

    public function test_batch_verification_keeps_article_and_chunk_paired_in_two_queries(): void
    {
        $project = ResearchProject::factory()->create();
        $a = Paper::create(['title' => 'A']);
        $b = Paper::create(['title' => 'B']);
        $quote = 'A shared sentence.';
        $this->analysis($project, $a, $quote);
        $this->analysis($project, $b, $quote.' And more.');
        $chunk = $project->documents()->where('paper_id', $a->id)->first()->chunks()->first();
        $run = $project->runs()->create(['status' => 'reviewing', 'workflow_state' => [
            'execution_mode' => 'independent', 'paper_ids' => [$a->id, $b->id],
        ]]);
        $refs = [['paper_id' => $a->id, 'chunk_id' => $chunk->id, 'quote' => $quote],
            ['paper_id' => $b->id, 'chunk_id' => $chunk->id, 'quote' => $quote]];
        $tools = app(ToolRegistry::class);
        $this->expectsDatabaseQueryCount(2);
        $checked = $tools->verifyEvidence(new AgentContext($project, $run), array_merge(...array_fill(0, 10, $refs)));
        $this->assertCount(10, $checked['valid']);
        $this->assertCount(10, $checked['invalid']);
        $this->assertSame([$a->id], array_values(array_unique(array_column($checked['valid'], 'paper_id'))));
    }

    public function test_recovers_sample_and_findings_only_from_the_projects_indexed_pdf(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = Paper::create(['title' => 'Survey']);
        $analysis = $this->analysis($project, $paper, "An overview. Findings suggest that teachers favour classroom discussion.\n");
        $this->analysis(ResearchProject::factory()->create(), $paper, 'The final sample consisted of 888 teachers.');
        $chunk = $project->documents()->first()->chunks()->create(['chunk_index' => 30, 'page_number' => 7,
            'content' => "Consent. The final sample consisted of 384 undergraduate and postgraduate students and 144\nteachers. Analysis."]);
        $data = ArticleGrounding::forProject($project, collect([$analysis]))->first()->structured_analysis;
        $this->assertSame('“The final sample consisted of 384 undergraduate and postgraduate students and 144 teachers.”', $data['sample']);
        $this->assertCount(2, $data['evidence_references']);
        $this->assertSame($chunk->id, $data['evidence_references'][1]['chunk_id']);
        $this->assertSame(7, $data['evidence_references'][1]['page_number']);
        $this->assertSame('Ambigu', $analysis->structured_analysis['sample']);
        $this->assertSame('Ambigu', $analysis->fresh()->structured_analysis['sample']);
        $project->documents()->update(['extraction_status' => 'failed']);
        $this->assertSame('Ambigu', ArticleGrounding::forProject($project, collect([$analysis]))->first()->structured_analysis['sample']);
    }

    public function test_opinion_label_is_used_only_for_explicit_front_matter_and_full_text(): void
    {
        $project = ResearchProject::factory()->create();
        $analysis = $this->analysis($project, Paper::create(['title' => 'Perspective']), "TYPEOpinion\nPUBLISHED12 May 2024");
        $other = $this->analysis($project, Paper::create(['title' => 'Survey']), 'In my opinion, TYPEOpinion is a label.');
        $items = ArticleGrounding::forProject($project, collect([$analysis, $other]));
        $this->assertSame('Artikel opini', $items[0]->structured_analysis['research_design']);
        $this->assertNull($items[0]->structured_analysis['sample']);
        $this->assertSame('Ambigu', $items[1]->structured_analysis['sample']);
        $analysis->evidence_level = 'needs_human_review';
        $this->assertSame('Ambigu', ArticleGrounding::forProject($project, collect([$analysis]))->first()->structured_analysis['sample']);
    }

    private function analysis(ResearchProject $project, Paper $paper, string $text): PaperAnalysis
    {
        $project->papers()->attach($paper);
        $doc = $project->documents()->create(['paper_id' => $paper->id, 'original_filename' => 'sample.pdf',
            'storage_path' => 'sample.pdf', 'mime_type' => 'application/pdf', 'file_size' => 100,
            'file_hash' => hash('sha256', $text), 'extraction_status' => 'indexed']);
        $doc->chunks()->create(['chunk_index' => 0, 'page_number' => 1, 'content' => $text]);

        return $project->analyses()->create(['paper_id' => $paper->id, 'analysis_model' => 'test',
            'evidence_level' => 'full_text', 'structured_analysis' => ['sample' => 'Ambigu']]);
    }
}
