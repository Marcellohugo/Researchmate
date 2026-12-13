<?php

namespace Tests\Feature;

use App\Models\Paper;
use App\Models\ResearchProject;
use App\Models\ResearchRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndependentAiInterfaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_and_article_reader_offer_separate_ai_forms_without_starting_a_workflow(): void
    {
        $project = ResearchProject::factory()->create();
        $papers = collect([$this->paper($project, 'Artikel pertama'), $this->paper($project, 'Artikel kedua')]);
        $project->runs()->create(['status' => 'completed']);
        $storeUrl = route('projects.ai.store', $project);

        $response = $this->actingAs($project->user)->get(route('projects.show', $project))->assertOk();
        $xpath = $this->xpath($response->getContent());
        $this->assertSame(3, $xpath->query('//form[@action="'.$storeUrl.'"]')->length);
        $this->assertSame(0, $xpath->query('//section[@id="project-ai"]//article[contains(@class, "rm-ai-card")]')->length);
        foreach (['planning' => 'Buat rencana'] as $action => $buttonLabel) {
            $forms = $xpath->query('//section[@id="project-ai"]//form[@action="'.$storeUrl.'" and input[@name="action" and @value="'.$action.'"]]');
            $this->assertSame(1, $forms->length, $action);
            $this->assertSame(1, $xpath->query('.//input[@name="_token"]', $forms->item(0))->length);
            $this->assertSame(0, $xpath->query('.//input[@name="paper_id"]', $forms->item(0))->length);
            $this->assertSame($buttonLabel, trim($xpath->query('.//button[@type="submit"]', $forms->item(0))->item(0)->textContent));
            $this->assertSame(1, $xpath->query('.//button[@aria-label]', $forms->item(0))->length);
            $this->assertSame(in_array($action, ['synthesizing', 'identifying_gaps'], true) ? 1 : 0, $xpath->query('.//template//input[@name="paper_ids[]"]', $forms->item(0))->length);
        }
        foreach (['synthesizing', 'identifying_gaps', 'verifying'] as $removedAction) {
            $this->assertSame(0, $xpath->query('//*[@data-ai-action="'.$removedAction.'"]')->length);
        }
        foreach ($papers as $paper) {
            $forms = $xpath->query('//article[@id="source-paper-'.$paper->id.'"]//form[@action="'.$storeUrl.'" and input[@name="action" and @value="analyzing"]]');
            $this->assertSame(1, $forms->length);
            $this->assertSame(1, $xpath->query('.//input[@name="paper_id" and @value="'.$paper->id.'"]', $forms->item(0))->length);
            $this->assertSame(1, $xpath->query('.//input[@name="_token"]', $forms->item(0))->length);
            $this->assertSame(1, $xpath->query('.//button[@aria-label="Analisis artikel: '.$paper->title.'"]', $forms->item(0))->length);
        }
        foreach (['start', 'resume', 'approve'] as $action) {
            $this->assertSame(0, $xpath->query('//form[@action="'.route('projects.workflow.'.$action, $project).'"]')->length);
        }
        $this->assertSame(0, $xpath->query('//nav[contains(@class, "rm-workspace-nav")]')->length);

        $paper = $papers->first();
        $reader = $this->get(route('projects.literature.show', [$project, $paper]))->assertOk();
        $readerXpath = $this->xpath($reader->getContent());
        $this->assertSame(1, $readerXpath->query('//form[@action="'.$storeUrl.'" and input[@name="action" and @value="analyzing"] and input[@name="paper_id" and @value="'.$paper->id.'"]]')->length);
        $this->assertSame(1, $readerXpath->query('//form[@action="'.$storeUrl.'"]')->length);
        $this->assertDatabaseCount('research_runs', 1);
    }

    public function test_article_buttons_explain_which_full_text_sources_are_ready_without_a_project_source_picker(): void
    {
        $project = ResearchProject::factory()->create();
        $cases = [
            'Abstrak saja' => ['Abstrak untuk ditelaah.', null, null, false, false],
            'Metadata kosong' => ['   ', null, null, false, false],
            'PDF terindeks' => [null, 'indexed', null, true, true],
            'PDF selesai belum diindeks' => [null, 'completed', null, false, false],
            'PDF terindeks kosong' => [null, 'indexed', null, false, false],
            'PDF diunduh' => ['Abstrak tersedia.', 'downloading', null, false, false],
            'PDF antre' => ['Abstrak tersedia.', 'queued', null, false, false],
            'PDF diproses' => ['Abstrak tersedia.', 'processing', null, false, false],
            'PDF menunggu' => ['Abstrak tersedia.', 'pending', null, false, false],
            'PDF gagal dengan abstrak' => ['Abstrak bukan isi lengkap.', 'failed', null, false, false],
            'PDF gagal tanpa abstrak' => [null, 'failed', null, false, false],
            'Analisis teks lengkap tersimpan' => [null, null, 'full_text', true, false],
            'Analisis abstrak lama' => [null, null, 'abstract_only', false, false],
            'Analisis perlu tinjauan' => [null, null, 'needs_human_review', false, false],
        ];
        $sources = [];
        foreach ($cases as $title => [$abstract, $documentStatus, $evidenceLevel, $aggregateReady, $analysisReady]) {
            $paper = $this->paper($project, $title);
            $paper->update(['abstract' => $abstract]);
            if ($documentStatus !== null) {
                $document = $project->documents()->create([
                    'paper_id' => $paper->id, 'original_filename' => $paper->id.'.pdf',
                    'storage_path' => 'private/'.$paper->id.'.pdf', 'mime_type' => 'application/pdf',
                    'file_size' => 100, 'file_hash' => hash('sha256', (string) $paper->id),
                    'extraction_status' => $documentStatus,
                ]);
                if ($documentStatus === 'indexed' && $title !== 'PDF terindeks kosong') {
                    $document->chunks()->create(['chunk_index' => 0, 'page_number' => 1, 'content' => 'Isi artikel lengkap untuk dianalisis.']);
                }
            }
            if ($evidenceLevel !== null) {
                $run = $this->independentRun($project, 'analyzing', 'completed', [$paper->id]);
                $project->analyses()->create([
                    'paper_id' => $paper->id, 'run_id' => $run->id,
                    'structured_analysis' => ['main_findings' => ['Temuan tersimpan.']],
                    'evidence_level' => $evidenceLevel, 'analysis_model' => 'test',
                ]);
            }
            $sources[] = [$paper, $aggregateReady, $analysisReady];
        }
        $foreignPaper = $this->paper(ResearchProject::factory()->create(), 'Sumber proyek lain');

        $response = $this->actingAs($project->user)->get(route('projects.show', $project))->assertOk();
        $xpath = $this->xpath($response->getContent());
        $picker = $xpath->query('//dialog[@data-modal="ai-sources"]');
        $this->assertSame(0, $picker->length);
        $this->assertSame(0, $xpath->query('//section[@id="project-ai"]//button[@aria-haspopup="dialog"]')->length);
        $response->assertDontSee($foreignPaper->title)->assertDontSeeText('Sumber AI');
        foreach ($sources as [$paper, $aggregateReady, $analysisReady]) {
            $button = $xpath->query('//article[@id="source-paper-'.$paper->id.'"]//*[@data-ai-action="analyzing"]//button[@type="submit"]')->item(0);
            $this->assertNotNull($button, $paper->title);
            $this->assertSame(! $analysisReady, $button->hasAttribute('disabled'), $paper->title);
        }
        $response->assertSeeText('PDF sedang disiapkan.')->assertSeeText('Isi lengkap artikel perlu diindeks sebelum analisis.');

        $metadata = $sources[1][0];
        $reader = $this->get(route('projects.literature.show', [$project, $metadata]))->assertOk();
        $this->assertSame(1, $this->xpath($reader->getContent())->query('//*[@data-ai-action="analyzing"]//button[@disabled]')->length);
        $reader->assertSeeText('Isi lengkap artikel perlu diindeks sebelum analisis.');
    }

    public function test_collection_search_data_contains_only_the_article_title_and_authors(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project, 'Judul Penelitian');
        $paper->update(['authors' => [['name' => 'Penulis Pertama'], ['display_name' => 'Penulis Kedua']], 'abstract' => 'Istilah rahasia hanya dalam abstrak.']);
        $run = $this->independentRun($project, 'analyzing', 'completed', [$paper->id]);
        $project->analyses()->create([
            'paper_id' => $paper->id, 'run_id' => $run->id,
            'structured_analysis' => ['main_findings' => ['Istilah khusus hasil analisis.']],
            'evidence_level' => 'abstract_only', 'analysis_model' => 'test',
        ]);

        $response = $this->actingAs($project->user)->get(route('projects.show', $project))->assertOk();
        $article = $this->xpath($response->getContent())->query('//article[@id="source-paper-'.$paper->id.'"]')->item(0);
        $this->assertSame('judul penelitian penulis pertama, penulis kedua', $article->getAttribute('data-source-search'));
        $response->assertDontSeeText('Istilah rahasia hanya dalam abstrak.')->assertSeeText('Istilah khusus hasil analisis.');
    }

    public function test_synthesis_and_gaps_are_shown_for_each_article_in_collection_and_reader(): void
    {
        $project = ResearchProject::factory()->create();
        $first = $this->paper($project, 'Artikel pertama');
        $second = $this->paper($project, 'Artikel kedua');
        foreach ([$first, $second] as $paper) {
            $run = $this->independentRun($project, 'analyzing', 'completed', [$paper->id]);
            $project->analyses()->create([
                'paper_id' => $paper->id, 'run_id' => $run->id, 'evidence_level' => 'full_text', 'analysis_model' => 'test',
                'structured_analysis' => ['main_findings' => 'Temuan '.$paper->title, 'article_synthesis' => 'Sintesis khusus '.$paper->title,
                    'research_gaps' => [['title' => 'Celah khusus '.$paper->title, 'description' => 'Kandidat dari artikel ini.', 'proposed_question' => 'Apa dampak jangka panjang?', 'suggested_methodology' => 'Studi longitudinal', 'evidence_references' => [], 'review_status' => 'insufficient_evidence']]],
            ]);
        }
        $response = $this->actingAs($project->user)->get(route('projects.show', $project))->assertOk();
        $xpath = $this->xpath($response->getContent());
        foreach ([$first, $second] as $paper) {
            $row = $xpath->query('//article[@id="source-paper-'.$paper->id.'"]')->item(0);
            $this->assertStringContainsString('Sintesis khusus '.$paper->title, $row->textContent);
            $this->assertStringContainsString('Celah khusus '.$paper->title, $row->textContent);
            $this->assertSame(3, $xpath->query('.//details[summary[normalize-space(.)="Hasil analisis" or normalize-space(.)="Sintesis artikel" or contains(normalize-space(.), "Kandidat celah riset")]]', $row)->length);
        }
        $reader = $this->get(route('projects.literature.show', [$project, $first]))->assertOk()
            ->assertSeeText('Sintesis khusus Artikel pertama')->assertSeeText('Celah khusus Artikel pertama')
            ->assertDontSeeText('Sintesis khusus Artikel kedua')->assertDontSeeText('Celah khusus Artikel kedua');
        $this->assertSame(1, $this->xpath($reader->getContent())->query('//details[@id="article-analysis"]')->length);
        $this->assertSame(0, $xpath->query('//*[@data-ai-action="verifying" or @data-ai-action="synthesizing" or @data-ai-action="identifying_gaps"]')->length);
    }

    public function test_pending_and_failed_actions_show_scoped_controls_without_hiding_successful_results(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project, 'Artikel yang dianalisis');
        $successful = $this->independentRun($project, 'planning', 'completed');
        $successful->update(['research_plan' => ['research_question' => 'Pertanyaan yang berhasil disimpan', 'planning_notes' => 'Rencana berhasil sebelumnya']]);
        $failed = $this->independentRun($project, 'planning', 'failed', [], ['error' => 'Model lokal belum menjawab.']);
        $pending = $this->independentRun($project, 'analyzing', 'pending', [$paper->id]);
        $foreign = $this->independentRun(ResearchProject::factory()->create(), 'planning', 'failed', [], ['error' => 'Kesalahan rahasia proyek lain']);

        $response = $this->actingAs($project->user)->get(route('projects.show', $project))->assertOk()
            ->assertSee('Pertanyaan yang berhasil disimpan')->assertSee('Rencana berhasil sebelumnya')
            ->assertSee('Model lokal belum menjawab.')->assertDontSee('Kesalahan rahasia proyek lain')
            ->assertSeeText('Lihat rencana penelitian');
        $xpath = $this->xpath($response->getContent());
        $retry = $xpath->query('//*[@data-ai-action="planning"]//form[@action="'.route('projects.ai.retry', [$project, $failed]).'"]');
        $this->assertSame(1, $retry->length);
        $this->assertSame(1, $xpath->query('.//input[@name="_token"]', $retry->item(0))->length);
        $this->assertSame(1, $xpath->query('.//button[@disabled]', $retry->item(0))->length);
        $cancel = $xpath->query('//article[@id="source-paper-'.$paper->id.'"]//form[@action="'.route('projects.ai.cancel', [$project, $pending]).'"]');
        $this->assertSame(1, $cancel->length);
        $this->assertSame(1, $xpath->query('.//input[@name="_token"]', $cancel->item(0))->length);
        $this->assertSame(0, $xpath->query('//form[@action="'.route('projects.ai.retry', [$project, $foreign]).'"]')->length);
        $response->assertSee('refreshStatus()', false);

        $pending->update(['status' => 'cancelled']);
        $response = $this->get(route('projects.show', $project))->assertOk()->assertViewHas('aiBusy', false);
        $xpath = $this->xpath($response->getContent());
        $this->assertSame(1, $xpath->query('//form[@action="'.route('projects.ai.retry', [$project, $failed]).'"]//button[not(@disabled)]')->length);
        $response->assertSee('Rencana berhasil sebelumnya')->assertDontSee('refreshStatus()', false);
    }

    public function test_invalidated_article_results_do_not_link_to_stale_chunks(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project, 'Artikel dengan sumber berubah');
        $run = $this->independentRun($project, 'analyzing', 'completed', [$paper->id]);
        $reference = ['paper_id' => $paper->id, 'chunk_id' => 99999, 'quote' => 'Kutipan dari sumber sebelum diindeks ulang.'];
        $project->analyses()->create([
            'paper_id' => $paper->id, 'run_id' => $run->id, 'evidence_level' => 'needs_human_review', 'analysis_model' => 'test',
            'structured_analysis' => ['main_findings' => 'Temuan historis.', 'analysis_status' => 'needs_human_review', 'article_synthesis' => 'Sintesis historis.', 'evidence_references' => [$reference],
                'research_gaps' => [['title' => 'Kandidat historis', 'description' => 'Memerlukan tinjauan.', 'evidence_references' => [$reference], 'review_status' => 'needs_human_review']]],
        ]);

        foreach ([route('projects.show', $project), route('projects.literature.show', [$project, $paper])] as $url) {
            $response = $this->actingAs($project->user)->get($url)->assertOk()->assertSeeText('Sumber telah berubah.');
            $this->assertSame(0, $this->xpath($response->getContent())->query('//a[@href="'.route('projects.evidence', [$project, 99999]).'"]')->length);
        }
    }

    public function test_status_api_returns_independent_action_status_without_private_snapshot_or_other_projects(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project, 'Judul sumber');
        $legacy = $project->runs()->create(['status' => 'completed']);
        $run = $this->independentRun($project, 'analyzing', 'pending', [$paper->id], ['input' => ['source_text' => 'Isi sumber privat tidak boleh ada pada API'], 'error' => 'Detail internal tidak untuk polling']);
        $foreign = $this->independentRun(ResearchProject::factory()->create(), 'planning', 'pending');

        $response = $this->actingAs($project->user)->getJson(route('api.projects.status', $project))->assertOk();
        $this->assertSame([['id' => $run->id, 'status' => 'pending', 'action' => 'analyzing', 'progress' => 0, 'status_label' => 'Menunggu antrean']], $response->json('ai_actions'));
        $this->assertNotContains($legacy->id, array_column($response->json('ai_actions'), 'id'));
        $this->assertNotContains($foreign->id, array_column($response->json('ai_actions'), 'id'));
        $response->assertDontSee('Isi sumber privat')->assertDontSee('Detail internal tidak untuk polling')->assertDontSee('workflow_state');
        $this->actingAs(User::factory()->create())->getJson(route('api.projects.status', $project))->assertForbidden();
    }

    public function test_article_progress_matches_saved_work_on_collection_reader_and_polling_without_claiming_early_completion(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = $this->paper($project, 'Artikel dengan progres');
        $run = $this->independentRun($project, 'analyzing', 'pending', [$paper->id]);
        $this->actingAs($project->user);

        foreach ([
            ['pending', 2, 5, 0],
            ['analyzing', 0, 5, 0],
            ['analyzing', 2, 5, 40],
            ['analyzing', 5, 5, 99],
            ['analyzing', 2, 0, 0],
            ['analyzing', -1, 5, 0],
            ['failed', 2, 5, 40],
            ['completed', 4, 5, 100],
        ] as [$status, $completed, $total, $expected]) {
            $state = $run->workflow_state;
            $state['analysis_progress'] = compact('completed', 'total');
            $run->update(['status' => $status, 'workflow_state' => $state]);
            $this->getJson(route('api.projects.status', $project))->assertOk()
                ->assertJsonPath('ai_actions.0.progress', $expected)
                ->assertJsonPath('ai_actions.0.status_label', __('workflow.'.$status))
                ->assertDontSee('analysis_progress');
            if ($status === 'failed') {
                continue;
            }
            foreach ([route('projects.show', $project), route('projects.literature.show', [$project, $paper])] as $url) {
                $response = $this->get($url)->assertOk();
                $xpath = $this->xpath($response->getContent());
                $control = $xpath->query('//*[@data-ai-action="analyzing" and @data-paper-id="'.$paper->id.'"]')->item(0);
                $this->assertNotNull($control);
                $this->assertStringContainsString($expected.'%', $control->textContent);
                if ($status !== 'completed') {
                    $this->assertStringContainsString('$event.detail.id === '.$run->id, $control->getAttribute('x-on:ai-progress.window'));
                    $this->assertSame(1, $xpath->query('.//*[@role="status" and @aria-live="polite"]', $control)->length);
                    $response->assertSee("new CustomEvent('ai-progress'", false);
                }
            }
        }
    }

    private function paper(ResearchProject $project, string $title): Paper
    {
        $paper = Paper::query()->create(['title' => $title, 'abstract' => 'Abstrak sumber untuk pengujian antarmuka.']);
        $project->papers()->attach($paper->id);

        return $paper;
    }

    private function independentRun(ResearchProject $project, string $action, string $status, array $paperIds = [], array $state = []): ResearchRun
    {
        return $project->runs()->create(['status' => $status, 'current_stage' => $action, 'workflow_state' => array_merge(['execution_mode' => 'independent', 'action' => $action, 'paper_ids' => $paperIds], $state)]);
    }

    private function xpath(string $content): \DOMXPath
    {
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.$content);

        return new \DOMXPath($document);
    }
}
