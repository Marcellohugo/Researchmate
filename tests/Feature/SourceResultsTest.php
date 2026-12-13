<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Paper;
use App\Models\PaperAnalysis;
use App\Models\ResearchGap;
use App\Models\ResearchProject;
use App\Models\ResearchRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SourceResultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_sources_attach_only_latest_project_analyses_to_owned_articles(): void
    {
        $project = ResearchProject::factory()->create();
        $other = ResearchProject::factory()->create();
        $paper = $this->paper($project, 'Judul asli');
        $withoutCurrentResult = $this->paper($project, 'Hasil lama saja');
        $foreignPaper = $this->paper($other, 'Artikel proyek lain');
        $project->papers()->updateExistingPivot($paper->id, ['metadata_overrides' => ['title' => 'Judul tinjauan proyek']]);
        $oldRun = $project->runs()->create(['status' => 'completed']);
        $latestRun = $project->runs()->create(['status' => 'analyzing']);
        $this->analysis($project, $paper, $oldRun, 'Temuan historis');
        $this->analysis($project, $withoutCurrentResult, $oldRun, 'Hasil lama tanpa pengganti');
        $current = $this->analysis($project, $paper, $latestRun, 'Temuan terbaru');
        $this->analysis($project, $foreignPaper, $latestRun, 'Artikel di luar koleksi');
        $this->analysis($other, $withoutCurrentResult, $latestRun, 'Analisis proyek lain');
        $document = Document::query()->create(['project_id' => $project->id, 'paper_id' => $paper->id, 'original_filename' => 'sumber.pdf', 'storage_path' => 'testing/source.pdf', 'mime_type' => 'application/pdf', 'file_size' => 100, 'file_hash' => hash('sha256', 'source-results'), 'extraction_status' => 'indexed']);

        $response = $this->actingAs($project->user)->get(route('projects.show', $project))->assertOk();

        $this->assertSame($latestRun->id, $response->viewData('latestRun')->id);
        $this->assertSame([$paper->id], $response->viewData('analysesByPaper')->keys()->all());
        $this->assertSame($current->id, $response->viewData('analysesByPaper')->get($paper->id)->id);
        $this->assertSame('Judul tinjauan proyek', $response->viewData('papers')->firstWhere('id', $paper->id)->title);
        $this->assertSame([$document->id], $response->viewData('documents')->modelKeys());
        $this->assertSame('Judul asli', $paper->fresh()->title);

        $html = new \DOMDocument;
        @$html->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        $xpath = new \DOMXPath($html);
        $article = $xpath->query('//article[@id="source-paper-'.$paper->id.'"]')->item(0);
        $otherArticle = $xpath->query('//article[@id="source-paper-'.$withoutCurrentResult->id.'"]')->item(0);
        $this->assertNotNull($article);
        $this->assertNotNull($otherArticle);
        $this->assertStringContainsString('Temuan terbaru', $article->textContent);
        $this->assertStringNotContainsString('Temuan terbaru', $otherArticle->textContent);
        $analysisDetails = $xpath->query('.//details[summary[normalize-space(.)="Hasil analisis"]]', $article);
        $this->assertSame(1, $analysisDetails->length);
        $this->assertFalse($analysisDetails->item(0)->hasAttribute('open'));
        $this->assertSame(0, $xpath->query('//pre')->length);
        $response->assertDontSeeText('Data ekstraksi lengkap')->assertDontSeeText('Rincian hasil lengkap');
        $response->assertDontSee('Temuan historis')->assertDontSee('Hasil lama tanpa pengganti')->assertDontSee('Artikel di luar koleksi')->assertDontSee('Analisis proyek lain');
    }

    public function test_gaps_use_explicit_owned_paper_links_once_and_preserve_unassigned_results(): void
    {
        $project = ResearchProject::factory()->create();
        $other = ResearchProject::factory()->create();
        $first = $this->paper($project, 'Artikel pertama');
        $second = $this->paper($project, 'Artikel kedua');
        $third = $this->paper($project, 'Artikel ketiga');
        $foreign = $this->paper($other, 'Artikel asing');
        $oldRun = $project->runs()->create(['status' => 'completed']);
        $latestRun = $project->runs()->create(['status' => 'completed']);
        $shared = $this->gap($project, $latestRun, 'Celah lintas artikel', ['paper_ids' => [$first->id, $first->id, (string) $first->id, $foreign->id], 'references' => [['paper_id' => $second->id], ['paper_id' => $second->id]], 'invalid_references' => [['paper_id' => $third->id]]]);
        $referenceOnly = $this->gap($project, $latestRun, 'Celah dari referensi', ['references' => [['paper_id' => (string) $third->id]]]);
        $invalid = $this->gap($project, $latestRun, 'Celah tanpa tautan sah', ['paper_ids' => [$foreign->id, true, 1.5, null, 'invalid', ['paper_id' => $first->id]], 'references' => [null, 'invalid', ['paper_id' => $foreign->id]], 'invalid_references' => [['paper_id' => $first->id]]]);
        $unlinked = $this->gap($project, $latestRun, 'Celah belum ditautkan', []);
        $unlinked->update(['description' => 'Artikel pertama dibahas di sini tanpa paper_id eksplisit.']);
        $this->gap($project, $oldRun, 'Celah historis', ['paper_ids' => [$first->id]]);
        $this->gap($other, $latestRun, 'Celah proyek lain', ['paper_ids' => [$first->id]]);

        $response = $this->actingAs($project->user)->get(route('projects.show', $project))->assertOk();
        $byPaper = $response->viewData('gapsByPaper');

        $this->assertSame([$shared->id], $byPaper->get($first->id)->pluck('id')->all());
        $this->assertSame([$shared->id], $byPaper->get($second->id)->pluck('id')->all());
        $this->assertSame([$referenceOnly->id], $byPaper->get($third->id)->pluck('id')->all());
        $this->assertFalse($byPaper->has($foreign->id));
        $this->assertSame([$unlinked->id, $invalid->id], $response->viewData('unassignedGaps')->pluck('id')->all());
        $this->assertSame($shared->supporting_evidence, $shared->fresh()->supporting_evidence);

        $html = new \DOMDocument;
        @$html->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        $xpath = new \DOMXPath($html);
        foreach ([$first, $second, $third] as $paper) {
            $article = $xpath->query('//article[@id="source-paper-'.$paper->id.'"]')->item(0);
            $this->assertNotNull($article);
            $this->assertSame($paper->id === $third->id ? 0 : 1, $xpath->query('.//h3[normalize-space(.)="Celah lintas artikel"]', $article)->length);
            $this->assertSame($paper->id === $third->id ? 1 : 0, $xpath->query('.//h3[normalize-space(.)="Celah dari referensi"]', $article)->length);
            $this->assertStringNotContainsString('Celah tanpa tautan sah', $article->textContent);
            $this->assertStringNotContainsString('Celah belum ditautkan', $article->textContent);
        }
        $fallback = $xpath->query('//details[summary[contains(normalize-space(.), "Kandidat celah belum tertaut ke artikel")]]');
        $this->assertSame(0, $xpath->query('//pre')->length);
        $response->assertDontSeeText('Data bukti lengkap');
        $this->assertSame(1, $fallback->length);
        $this->assertStringContainsString('Celah tanpa tautan sah', $fallback->item(0)->textContent);
        $this->assertStringContainsString('Celah belum ditautkan', $fallback->item(0)->textContent);
        $this->assertFalse($fallback->item(0)->hasAttribute('open'));
        $response->assertDontSee('Celah historis')->assertDontSee('Celah proyek lain');
    }

    public function test_new_run_without_results_never_falls_back_to_historical_or_legacy_analysis(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project, 'Artikel dengan riwayat');
        $this->analysis($project, $paper, null, 'Analisis tanpa run lama');
        $oldRun = $project->runs()->create(['status' => 'completed']);
        $this->analysis($project, $paper, $oldRun, 'Analisis historis');
        $this->gap($project, $oldRun, 'Celah historis', ['paper_ids' => [$paper->id]]);
        $project->runs()->create(['status' => 'pending']);

        $response = $this->actingAs($project->user)->get(route('projects.show', $project))->assertOk();

        $this->assertTrue($response->viewData('analysesByPaper')->isEmpty());
        $this->assertTrue($response->viewData('gapsByPaper')->get($paper->id)->isEmpty());
        $this->assertTrue($response->viewData('unassignedGaps')->isEmpty());
    }

    public function test_sources_without_a_run_have_no_results_and_remain_private(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project, 'Artikel belum diproses');
        $this->analysis($project, $paper, null, 'Analisis legacy tidak ditampilkan');

        $response = $this->actingAs($project->user)->get(route('projects.show', $project))->assertOk();
        $this->assertNull($response->viewData('latestRun'));
        $this->assertTrue($response->viewData('analysesByPaper')->isEmpty());
        $this->assertTrue($response->viewData('gapsByPaper')->get($paper->id)->isEmpty());
        $this->assertTrue($response->viewData('unassignedGaps')->isEmpty());

        $this->actingAs(User::factory()->create())->get(route('projects.show', $project))->assertForbidden();
        $this->get(route('projects.show', $project))->assertForbidden();
    }

    private function paper(ResearchProject $project, string $title): Paper
    {
        $paper = Paper::query()->create(['title' => $title]);
        $project->papers()->attach($paper->id);

        return $paper;
    }

    private function analysis(ResearchProject $project, Paper $paper, ?ResearchRun $run, string $finding): PaperAnalysis
    {
        return PaperAnalysis::query()->create(['project_id' => $project->id, 'paper_id' => $paper->id, 'run_id' => $run?->id, 'structured_analysis' => ['main_findings' => [$finding]], 'evidence_level' => 'abstract_only', 'analysis_model' => 'test']);
    }

    /** @param array<string, mixed> $evidence */
    private function gap(ResearchProject $project, ResearchRun $run, string $title, array $evidence): ResearchGap
    {
        return ResearchGap::query()->create(['project_id' => $project->id, 'run_id' => $run->id, 'title' => $title, 'category' => 'methodological', 'description' => 'Kandidat memerlukan tinjauan.', 'supporting_evidence' => $evidence]);
    }
}
