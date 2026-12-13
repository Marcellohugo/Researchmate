<?php

namespace Tests\Feature;

use App\Models\DraftAssessment;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Services\Reports\DraftEvidence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectCollectionFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_collection_guides_the_owner_from_pdf_analysis_to_assessing_only_the_current_draft(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = Paper::create(['title' => 'Artikel pendidikan']);
        $project->papers()->attach($paper);
        $url = route('projects.show', $project);
        $this->actingAs($project->user)->get($url)->assertOk()
            ->assertSeeText('0 dari 1 artikel siap dirangkum.')
            ->assertDontSeeText('Susun tinjauan pustaka');

        $run = $project->runs()->create(['status' => 'completed', 'workflow_state' => [
            'execution_mode' => 'independent', 'action' => 'analyzing', 'paper_ids' => [$paper->id],
        ]]);
        $analysis = $project->analyses()->create([
            'run_id' => $run->id, 'paper_id' => $paper->id, 'analysis_model' => 'test',
            'evidence_level' => 'full_text', 'structured_analysis' => ['methodology' => 'Wawancara'],
        ]);
        $this->get($url)->assertOk()->assertSeeText('1 dari 1 artikel siap dirangkum.')
            ->assertSeeText('Susun tinjauan pustaka')->assertDontSeeText('Nilai klaim');

        $state = [
            'execution_mode' => 'independent', 'action' => 'reviewing', 'paper_ids' => [$paper->id],
            'project_snapshot' => $project->only('research_question'), 'input' => ['analysis_ids' => [$analysis->id]],
            'reviewing' => ['title' => 'Draf', 'sections' => [
                ['heading' => DraftEvidence::NARRATIVE[0], 'paragraphs' => [DraftEvidence::NO_EVIDENCE]],
            ]],
        ];
        $empty = $project->runs()->create(['status' => 'completed', 'workflow_state' => $state]);
        $this->get($url)->assertOk()->assertSeeText('Draf belum memuat klaim untuk dinilai.')
            ->assertDontSee(route('projects.reviews.assessments', [$project, $empty]));

        $state['reviewing']['sections'][0]['paragraphs'] = ['Penulis mewawancarai mahasiswa.'];
        $review = $project->runs()->create(['status' => 'completed', 'workflow_state' => $state]);
        $assessment = route('projects.reviews.assessments', [$project, $review]);
        $this->get($url)->assertOk()->assertSee($assessment)->assertSeeText('Nilai klaim · 0/2 penilai');
        foreach (['A' => 'Lanjutkan penilaian · 1/2 penilai', 'B' => 'Lihat evaluasi · 2/2 penilai'] as $name => $label) {
            DraftAssessment::create([
                'run_id' => $review->id, 'reviewer' => $name, 'reviewer_key' => $name,
                'claims' => DraftEvidence::claims($state['reviewing']), 'ratings' => [],
            ]);
            $this->get($url)->assertOk()->assertSee($assessment)->assertSeeText($label);
        }

        $project->update(['research_question' => 'Bagaimana peran mahasiswa?']);
        $this->get($url)->assertOk()->assertSeeText('Draf perlu diperbarui')
            ->assertSeeText('Perbarui tinjauan')->assertSeeText('Baca draf terakhir')
            ->assertDontSee($assessment)->assertDontSeeText('2/2 penilai');
    }
}
