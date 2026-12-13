<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Memeriksa ResearchInterfaceTest melalui kondisi awal, aksi yang dijalankan, serta assertion hasil dan efek samping. */
class ResearchInterfaceTest extends TestCase
{
    use RefreshDatabase;

    // Skenario: Seluruh halaman proyek terhubung serta mewajibkan kepemilikan.
    public function test_every_project_page_is_connected_and_requires_ownership(): void
    {
        $owner = User::factory()->create();
        $project = ResearchProject::factory()->for($owner)->create(['title' => 'Penelitian sumber nyata']);
        $this->actingAs($owner);
        foreach (['show', 'chat.index'] as $page) {
            $this->get(route('projects.'.$page, $project))->assertOk()->assertSee('ResearchMate</title>', false)
                ->assertDontSee('ResearchMate AI</title>', false);
        }
        foreach (['literature.index', 'documents.index', 'matrix', 'gaps', 'agents', 'reports'] as $page) {
            $this->get(route('projects.'.$page, $project))->assertRedirect(route('projects.show', $project).'#project-literature');
        }
        $this->get(route('projects.edit', $project))->assertRedirect(route('projects.show', $project));
        $this->getJson(route('api.projects.status', $project))->assertOk()->assertJsonPath('project.id', $project->id)->assertJsonPath('run', null);
        $this->actingAs(User::factory()->create());
        foreach (['show', 'edit', 'literature.index', 'documents.index', 'matrix', 'gaps', 'agents', 'chat.index', 'reports'] as $page) {
            $this->get(route('projects.'.$page, $project))->assertForbidden();
        }
        $this->getJson(route('api.projects.status', $project))->assertForbidden();
    }

    // Skenario: Dasbor hanya menampilkan proyek akun aktif tanpa statistik tambahan.
    public function test_dashboard_projects_are_scoped_to_current_user_without_statistics(): void
    {
        $owner = User::factory()->create();
        ResearchProject::factory()->for($owner)->create(['title' => 'Proyek milik saya']);
        ResearchProject::factory()->count(2)->create(['title' => 'Proyek pengguna lain']);
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('Proyek milik saya')->assertDontSee('Proyek pengguna lain')->assertViewMissing('stats');
    }

    public function test_floating_conversation_panel_follows_project_context_and_replaces_chat_tab(): void
    {
        $owner = User::factory()->create();
        $projects = ResearchProject::factory()->count(2)->for($owner)->create();
        $this->actingAs($owner);

        foreach ($projects as $project) {
            foreach (['show'] as $page) {
                $response = $this->get(route('projects.'.$page, $project))->assertOk();
                $html = new \DOMDocument;
                @$html->loadHTML($response->getContent());
                $xpath = new \DOMXPath($html);
                $chatUrl = route('projects.chat.index', $project);
                $this->assertSame(1, $xpath->query('//button[@class="rm-project-chat" and @aria-controls="research-chat-'.$project->id.'" and @aria-expanded="false"]')->length);
                $this->assertSame(0, $xpath->query('//nav[@aria-label="Bagian proyek"]//a[@href="'.$chatUrl.'"]')->length);
            }

            $this->get(route('projects.chat.index', $project))->assertOk()
                ->assertDontSee('class="rm-project-chat"', false)
                ->assertSee('action="'.route('projects.chat.store', $project).'"', false)
                ->assertSeeText('Kirim pertanyaan');
        }

        foreach (['dashboard', 'projects.create'] as $page) {
            $this->get(route($page))->assertOk()->assertDontSee('class="rm-project-chat"', false);
        }
    }

    public function test_account_settings_move_to_the_header_without_losing_project_access(): void
    {
        $project = ResearchProject::factory()->create(['title' => 'Riset dari dasbor']);
        $this->actingAs($project->user);

        $this->get(route('dashboard'))->assertOk()
            ->assertSee('href="'.route('projects.show', $project).'"', false)
            ->assertSeeText($project->title);

        foreach ([route('dashboard'), route('projects.show', $project), route('profile.edit')] as $url) {
            $response = $this->get($url)->assertOk()->assertDontSeeText('Pengaturan AI');
            $html = new \DOMDocument;
            @$html->loadHTML($response->getContent());
            $xpath = new \DOMXPath($html);
            $this->assertSame(0, $xpath->query('//*[@data-flux-sidebar or @id="research-sidebar"]')->length);
            $this->assertSame(0, $xpath->query('//button[@aria-controls="research-sidebar"]')->length);
            $this->assertSame(2, $xpath->query('//header//nav[@aria-label="Navigasi utama"]//a')->length);
            $this->assertSame(1, $xpath->query('//header//nav//a[@href="'.route('dashboard').'" and @aria-label="Dasbor"]')->length);
            $this->assertSame(1, $xpath->query('//header//nav//a[@aria-label="Cari OpenAlex"]')->length);
            $searchUrl = route('openalex.index', $url === route('projects.show', $project) ? ['project' => $project->id] : []);
            $this->assertSame(1, $xpath->query('//header//nav//a[@href="'.$searchUrl.'" and @aria-label="Cari OpenAlex"]')->length);
            $this->assertSame(0, $xpath->query('//dialog[@data-modal="app-navigation"]')->length);
            if ($url === route('dashboard')) {
                $this->assertSame(1, $xpath->query('//header//nav//a[@aria-label="Dasbor" and @aria-current="page"]')->length);
            }
            $this->assertSame(1, $xpath->query('//header//ui-menu//a[@href="'.route('profile.edit').'" and contains(normalize-space(.), "Pengaturan akun")]')->length);
            $this->assertSame(0, $xpath->query('//header//a[@href="'.route('appearance.edit').'"]')->length);
            $this->assertSame(1, $xpath->query('//header//ui-submenu//ui-menu[@position="left start"]//ui-menu-radio-group[@aria-label="Tampilan"]')->length);
            $this->assertSame(1, $xpath->query('//header//a[@href="'.route('dashboard').'" and @aria-label="ResearchMate — Dasbor"]')->length);
            $this->assertSame('ResearchMate', trim($xpath->query('//header//a[@aria-label="ResearchMate — Dasbor"]')->item(0)->textContent));
        }
    }

    public function test_project_has_one_collection_page_without_workspace_tabs_or_sequential_analysis_panels(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'online']);
        $this->actingAs($project->user);

        $response = $this->get(route('projects.show', $project))->assertOk()
            ->assertSeeText('Detail penelitian')->assertSeeText('Koleksi literatur');
        foreach (['Langkah berikutnya', 'Aktivitas enam agen', 'Laporan dan bukti'] as $removed) {
            $response->assertDontSeeText($removed);
        }
        $html = new \DOMDocument;
        @$html->loadHTML($response->getContent());
        $xpath = new \DOMXPath($html);
        foreach (['project-ai', 'project-literature', 'project-review'] as $section) {
            $this->assertSame(1, $xpath->query('//nav[@aria-label="Bagian proyek"]//a[@href="#'.$section.'"]')->length);
            $this->assertSame(1, $xpath->query('//*[@id="'.$section.'"]')->length);
        }
        $this->assertSame(1, $xpath->query('//*[@id="project-literature"]')->length);
        $this->assertSame(0, $xpath->query('//*[@id="project-literature"]//button[contains(normalize-space(.), "Cari OpenAlex")]')->length);
        $this->assertSame(0, $xpath->query('//dialog[@data-modal="search-openalex"]')->length);
    }

    public function test_source_collection_preserves_locked_uploads_without_reintroducing_workflow_selection(): void
    {
        $owner = User::factory()->create();
        $project = ResearchProject::factory()->for($owner)->create(['research_mode' => 'online']);
        $paper = Paper::query()->create(['title' => 'Artikel sumber uji', 'authors' => ['Nama Penulis'], 'abstract' => 'Abstrak asli.', 'metadata_source' => 'uploaded_filename']);
        $project->papers()->attach($paper->id, ['is_selected' => true]);
        $document = Document::query()->create(['project_id' => $project->id, 'paper_id' => $paper->id, 'original_filename' => 'sumber-uji.pdf', 'storage_path' => 'testing/sumber-uji.pdf', 'mime_type' => 'application/pdf', 'file_size' => 1234, 'file_hash' => hash('sha256', 'source-ui'), 'extraction_status' => 'indexed']);
        $this->actingAs($owner);

        foreach ([null, 'awaiting_paper_selection', 'analyzing', 'completed'] as $status) {
            $run = $status === null ? null : $project->runs()->create(['status' => $status]);
            $response = $this->get(route('projects.show', $project))->assertOk()
                ->assertSeeText('Artikel sumber uji')->assertSeeText('PDF siap dibaca')
                ->assertDontSeeText('Abstrak dan rincian sumber')->assertDontSeeText('Abstrak asli.')
                ->assertSee('href="'.route('projects.literature.show', [$project, $paper]).'"', false);
            $html = new \DOMDocument;
            @$html->loadHTML($response->getContent());
            $xpath = new \DOMXPath($html);
            $locked = in_array($status, ['awaiting_paper_selection', 'analyzing'], true);
            $article = $xpath->query('//article[@id="source-paper-'.$paper->id.'"]')->item(0);
            $readerLink = 'a[@href="'.route('projects.literature.show', [$project, $paper]).'"]';
            $this->assertSame(1, $xpath->query('.//'.$readerLink, $article)->length);
            $this->assertSame(1, $xpath->query('.//h3/'.$readerLink, $article)->length);
            $this->assertSame($locked ? 1 : 0, $xpath->query('.//input[@type="checkbox" and @disabled]', $article)->length);
            $this->assertSame(1, $xpath->query('.//input[@type="checkbox" and @value="'.$paper->id.'"]', $article)->length);
            $deleteForm = $xpath->query('//form[@action="'.route('projects.literature.destroy', $project).'" and input[@name="_method" and @value="DELETE"]]')->item(0);
            $this->assertNotNull($deleteForm);
            $this->assertSame(1, $xpath->query('.//input[@name="_token"]', $deleteForm)->length);
            $this->assertStringContainsString('window.confirm', $deleteForm->getAttribute('x-on:submit'));
            $this->assertSame(0, $xpath->query('//form[@action="'.route('projects.literature.select', $project).'"]//input[@name="paper_ids[]"]')->length);
            $this->assertSame($locked ? 1 : 0, $xpath->query('//form[@action="'.route('projects.documents.store', $project).'"]/fieldset[@disabled]')->length);
            $this->assertSame(0, $xpath->query('//form[@action="'.route('projects.documents.destroy', [$project, $document]).'"]')->length);
            $run?->delete();
        }
    }

    public function test_optional_project_form_details_open_when_they_have_validation_errors(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->from(route('projects.create'))->post(route('projects.store'), [
            'title' => 'Kajian sumber', 'topic' => 'Pendidikan', 'research_question' => 'Bagaimana hasilnya?',
            'language' => 'id', 'research_mode' => 'offline', 'target_papers' => 2, 'year_from' => 2025, 'year_to' => 2020,
        ])->assertRedirect(route('projects.create'))->assertSessionHasErrors('year_to');
        $form = view('projects.form', ['errors' => session('errors')])->render();
        $html = new \DOMDocument;
        @$html->loadHTML($form);
        $xpath = new \DOMXPath($html);
        $this->assertSame(1, $xpath->query('//details[@open]//input[@name="year_to"]')->length);
        foreach (['title', 'topic', 'research_question', 'target_papers'] as $field) {
            $this->assertSame(1, $xpath->query('//*[@name="'.$field.'" and @required]')->length);
        }
    }

    public function test_project_retains_only_cancellation_for_existing_workflows_with_csrf_protection(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);

        foreach ([null, 'cancelled', 'completed', 'awaiting_paper_selection', 'awaiting_approval', 'failed', 'planning'] as $status) {
            $project = ResearchProject::factory()->for($owner)->create();
            if ($status !== null) {
                $project->runs()->create(['status' => $status]);
            }
            $response = $this->get(route('projects.show', $project))->assertOk();
            $html = new \DOMDocument;
            @$html->loadHTML($response->getContent());
            $xpath = new \DOMXPath($html);
            foreach (['start', 'resume', 'approve'] as $action) {
                $this->assertSame(0, $xpath->query('//form[@action="'.route('projects.workflow.'.$action, $project).'"]')->length);
            }
            $locked = $status !== null && ! in_array($status, ['completed', 'cancelled'], true);
            $this->assertSame($locked ? 1 : 0, $xpath->query('//form[@action="'.route('projects.workflow.cancel', $project).'"]')->length);
            foreach ($xpath->query('//form[@method="POST"]') as $form) {
                $this->assertSame(1, $xpath->query('.//input[@name="_token"]', $form)->length);
            }
        }
    }

    public function test_project_hides_history_and_places_delete_by_title_and_edit_by_settings_without_erasing_audit_data(): void
    {
        $project = ResearchProject::factory()->create();
        $history = $project->history()->create(['user_id' => $project->user_id, 'action' => 'created', 'payload' => ['title' => $project->title]]);
        $run = $project->runs()->create(['status' => 'completed', 'workflow_state' => ['failures' => [
            ['stage' => 'planning', 'attempt' => 1, 'at' => '2026-10-27T09:00:00+07:00', 'error' => 'Kendala historis tersimpan'],
        ]]]);
        $step = $run->steps()->create(['agent_name' => 'planner', 'step_name' => 'planning', 'status' => 'completed', 'duration_ms' => 1200, 'output_payload' => ['private' => 'Payload historis tersimpan']]);
        $run->steps()->create(['agent_name' => 'planner', 'step_name' => 'tool:search_openalex', 'status' => 'failed']);

        $this->actingAs($project->user);
        $this->get(route('projects.matrix', $project))->assertRedirect(route('projects.show', $project).'#project-literature');
        $response = $this->get(route('projects.show', $project))->assertOk();
        foreach (['Riwayat proses', 'Riwayat kendala', 'Riwayat proyek', 'Kelola proyek', 'Duplikasi pengaturan', 'Kendala historis tersimpan', 'Payload historis tersimpan'] as $hidden) {
            $response->assertDontSeeText($hidden);
        }
        $html = new \DOMDocument;
        @$html->loadHTML($response->getContent());
        $xpath = new \DOMXPath($html);
        $deleteAction = route('projects.destroy', $project);
        $this->assertSame(1, $xpath->query('//*[@id="project-heading" and .//h1]//form[@action="'.$deleteAction.'" and .//input[@name="_method" and @value="DELETE"]]')->length);
        $edit = $xpath->query('//*[@id="project-settings"]//button[@type="button" and contains(normalize-space(.), "Ubah proyek")]')->item(0);
        $this->assertNotNull($edit);
        $this->assertStringContainsString('editing', $edit->getAttribute('x-on:click'));
        $this->assertFalse($edit->hasAttribute('x-show'));
        $this->assertSame('editing || false', $edit->getAttribute('x-bind:disabled'));
        $this->assertSame(1, $xpath->query('.//svg[@aria-hidden="true"]', $edit)->length);
        $this->assertSame(1, $xpath->query('//form[@action="'.$deleteAction.'" and .//input[@name="_method" and @value="DELETE"]]')->length);
        $form = $xpath->query('//form[@action="'.$deleteAction.'" and .//input[@name="_method" and @value="DELETE"]]')->item(0);
        $this->assertStringContainsString('window.confirm', $form->getAttribute('x-on:submit'));
        $this->assertSame(1, $xpath->query('.//input[@name="_token"]', $form)->length);
        $this->assertSame(1, $xpath->query('.//input[@name="_method" and @value="DELETE"]', $form)->length);
        $this->get(route('projects.literature.index', $project))->assertRedirect(route('projects.show', $project).'#project-literature');
        $this->assertDatabaseHas('project_history', ['id' => $history->id]);
        $this->assertSame(['private' => 'Payload historis tersimpan'], $step->fresh()->output_payload);
        $this->assertSame('Kendala historis tersimpan', $run->fresh()->workflow_state['failures'][0]['error']);
        $this->assertDatabaseCount('agent_steps', 2);
    }

    public function test_collection_validation_reopens_only_its_own_popup_and_keeps_settings_locked(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'online']);
        $url = route('projects.show', $project);
        $this->actingAs($project->user)->get($url)->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->from($url)->post(route('projects.documents.store', $project), [])->assertRedirect($url)->assertSessionHasErrors('pdf');
        $response = $this->get($url)->assertOk();
        $html = new \DOMDocument;
        @$html->loadHTML($response->getContent());
        $xpath = new \DOMXPath($html);
        $modal = $xpath->query('//dialog[@data-modal="upload-pdf"]/parent::ui-modal')->item(0);
        $this->assertStringContainsString('true &&', $modal->getAttribute('x-init'));
        $this->assertSame(1, $xpath->query('.//*[@name="pdf" and @aria-invalid="true"]', $modal)->length);
        $settingsModal = $xpath->query('//dialog[@data-modal="project-settings"]/parent::ui-modal')->item(0);
        $this->assertNotNull($settingsModal);
        $this->assertStringContainsString('false &&', $settingsModal->getAttribute('x-init'));
        $this->assertSame(1, $xpath->query('//form[@id="project-edit-form"]//fieldset[@disabled]')->length);
    }

    public function test_project_settings_popup_keeps_saved_fields_and_reopens_validation_before_saving_changes(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'online']);
        $saved = $project->refresh()->getAttributes();
        $url = route('projects.show', $project);
        $response = $this->actingAs($project->user)->get($url)->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $html = new \DOMDocument;
        @$html->loadHTML($response->getContent());
        $xpath = new \DOMXPath($html);
        $trigger = $xpath->query('//*[@id="project-heading"]//button[@aria-haspopup="dialog" and contains(normalize-space(.), "Detail penelitian")]')->item(0);
        $this->assertNotNull($trigger);
        $this->assertSame(1, $xpath->query('.//svg[@aria-hidden="true"]', $trigger)->length);
        $dialog = $xpath->query('//dialog[@data-modal="project-settings" and not(@open)]')->item(0);
        $this->assertNotNull($dialog);
        $this->assertSame(1, $xpath->query('.//section[@id="project-settings" and @aria-labelledby="project-settings-heading"]//h2[@id="project-settings-heading"]', $dialog)->length);
        $settingsModal = $dialog->parentNode;
        $this->assertStringContainsString('false &&', $settingsModal->getAttribute('x-init'));
        $this->assertStringContainsString("setAttribute('aria-labelledby', 'project-settings-heading')", $settingsModal->getAttribute('x-init'));
        $this->assertSame(0, $xpath->query('//details[@id="project-settings"]')->length);
        $this->assertSame(0, $xpath->query('//form[@id="project-edit-form" and not(ancestor::dialog[@data-modal="project-settings"])]')->length);
        $form = $xpath->query('//*[@id="project-settings"]//form[@id="project-edit-form" and @action="'.route('projects.update', $project).'" and @method="POST"]')->item(0);
        $this->assertNotNull($form);
        $this->assertFalse($form->hasAttribute('x-show'));
        $this->assertSame(0, $xpath->query('ancestor::*[@x-show="editing" or @x-cloak]', $form)->length);
        $this->assertSame(1, $xpath->query('.//input[@name="_token"]', $form)->length);
        $this->assertSame(1, $xpath->query('.//input[@name="_method" and @value="PUT"]', $form)->length);
        foreach (['title', 'topic', 'research_question', 'target_papers', 'language', 'keywords', 'discipline', 'year_from', 'year_to', 'description', 'objectives'] as $field) {
            $this->assertSame(1, $xpath->query('.//*[@name="'.$field.'"]', $form)->length);
            $this->assertSame(0, $xpath->query('.//details[not(@open)]//*[@name="'.$field.'"]', $form)->length);
        }
        $this->assertSame(1, $xpath->query('.//a[@href="'.$url.'" and contains(normalize-space(.), "Batal")]', $form)->length);
        $this->assertSame(1, $xpath->query('.//div[@x-cloak and @x-show="editing"]//button[contains(normalize-space(.), "Simpan perubahan")]', $form)->length);
        $fieldset = $xpath->query('.//fieldset', $form)->item(0);
        $this->assertNotNull($fieldset);
        $this->assertTrue($fieldset->hasAttribute('disabled'));
        $this->assertSame('!editing || false', $fieldset->getAttribute('x-bind:disabled'));

        $this->from($url)->put(route('projects.update', $project), [
            'title' => '', 'topic' => 'Topik percobaan belum tersimpan', 'research_question' => $project->research_question,
            'research_mode' => 'online', 'target_papers' => 3, 'language' => 'en',
            'keywords' => 'kata kunci belum tersimpan', 'year_from' => 2025, 'year_to' => 2020,
        ])->assertRedirect($url)->assertSessionHasErrors(['title', 'year_to']);
        $response = $this->get($url)->assertOk()->assertSeeText('Kata kunci');
        $html = new \DOMDocument;
        @$html->loadHTML($response->getContent());
        $xpath = new \DOMXPath($html);
        $form = $xpath->query('//form[@id="project-edit-form"]')->item(0);
        $state = $xpath->query('ancestor::*[contains(@x-data, "editing")][1]', $form)->item(0);
        $this->assertMatchesRegularExpression('/editing\s*:\s*true/', $state->getAttribute('x-data'));
        $settingsModal = $xpath->query('//dialog[@data-modal="project-settings"]/parent::ui-modal')->item(0);
        $this->assertNotNull($settingsModal);
        $this->assertStringContainsString('true &&', $settingsModal->getAttribute('x-init'));
        $this->assertSame(1, $xpath->query('.//input[@name="title" and @value=""]', $form)->length);
        $this->assertSame(1, $xpath->query('.//input[@name="topic" and @value="Topik percobaan belum tersimpan"]', $form)->length);
        $this->assertSame(1, $xpath->query('.//input[@name="keywords" and @value="kata kunci belum tersimpan"]', $form)->length);
        $this->assertSame(1, $xpath->query('.//input[@name="year_to" and @value="2020"]', $form)->length);
        $this->assertSame(0, $xpath->query('.//fieldset[@disabled]', $form)->length);
        $modal = $xpath->query('//dialog[@data-modal="upload-pdf"]/parent::ui-modal')->item(0);
        $this->assertStringContainsString('false &&', $modal->getAttribute('x-init'));
        $this->assertSame(0, $xpath->query('//dialog[@data-modal="upload-pdf"]//*[@aria-invalid="true"]')->length);
        $this->assertSame($saved, $project->fresh()->getAttributes());
        $this->assertDatabaseCount('project_history', 0);

        $validInput = $project->only(['title', 'topic', 'research_question', 'research_mode', 'target_papers', 'language', 'keywords', 'discipline', 'year_from', 'year_to', 'description', 'objectives']);
        $validInput['title'] = 'Judul proyek tersimpan dari pop-up';
        $this->from($url)->put(route('projects.update', $project), $validInput)->assertRedirect($url)->assertSessionHasNoErrors();
        $this->assertSame($validInput['title'], $project->fresh()->title);
        $response = $this->get($url)->assertOk();
        $html = new \DOMDocument;
        @$html->loadHTML($response->getContent());
        $xpath = new \DOMXPath($html);
        $settingsModal = $xpath->query('//dialog[@data-modal="project-settings"]/parent::ui-modal')->item(0);
        $this->assertStringContainsString('false &&', $settingsModal->getAttribute('x-init'));
        $this->assertSame(1, $xpath->query('//dialog[@data-modal="project-settings"]//input[@name="title" and @value="'.$validInput['title'].'"]')->length);
        $this->assertDatabaseCount('project_history', 1);
    }

    public function test_removed_analysis_page_keeps_saved_plans_without_displaying_them(): void
    {
        $project = ResearchProject::factory()->create();
        $run = $project->runs()->create(['status' => 'completed', 'research_plan' => ['planning_notes' => 'Catatan rencana tetap tersimpan']]);
        $this->actingAs($project->user);
        foreach (['matrix', 'agents', 'reports'] as $page) {
            $this->get(route('projects.'.$page, $project))->assertRedirect(route('projects.show', $project).'#project-literature');
        }
        $this->get(route('projects.show', $project))->assertOk()
            ->assertSeeText('Rencana penelitian')->assertDontSeeText('Catatan rencana tetap tersimpan');
        $this->assertSame('Catatan rencana tetap tersimpan', $run->fresh()->research_plan['planning_notes']);
    }

    public function test_project_details_are_visible_with_complete_metadata_and_honest_empty_values(): void
    {
        $description = str_repeat('Latar belakang penelitian dengan sumber terverifikasi. ', 12).'<script>window.injected = true</script>';
        $project = ResearchProject::factory()->create([
            'title' => 'Kajian keterampilan mahasiswa', 'research_question' => 'Bagaimana sumber membantu evaluasi argumen?',
            'topic' => 'Evaluasi argumen ilmiah', 'discipline' => 'Pendidikan tinggi', 'keywords' => 'argumen, evaluasi, sumber',
            'objectives' => 'Membandingkan ketepatan evaluasi argumen.', 'description' => $description,
            'year_from' => 2020, 'year_to' => 2026, 'target_papers' => 12, 'research_mode' => 'online', 'language' => 'en',
        ]);
        $papers = collect([
            Paper::query()->create(['title' => 'Artikel dipilih']),
            Paper::query()->create(['title' => 'Artikel belum dipilih']),
        ]);
        $project->papers()->attach($papers[0]->id, ['is_selected' => true]);
        $project->papers()->attach($papers[1]->id);
        $document = $project->documents()->create(['paper_id' => $papers[0]->id, 'original_filename' => 'sumber.pdf', 'storage_path' => 'testing/sumber.pdf', 'mime_type' => 'application/pdf', 'file_size' => 123, 'file_hash' => hash('sha256', 'details-source'), 'extraction_status' => 'indexed']);
        $report = $project->artifacts()->create(['artifact_type' => 'markdown_report', 'storage_path' => 'testing/laporan.md']);
        $otherProject = ResearchProject::factory()->create();
        $otherProject->papers()->attach($papers[0]->id, ['is_selected' => true]);
        $otherProject->documents()->save($document->replicate());
        $otherProject->artifacts()->save($report->replicate());

        $response = $this->actingAs($project->user)->get(route('projects.show', $project))->assertOk();
        $response->assertDontSee('<script>window.injected = true</script>', false);
        $html = new \DOMDocument;
        @$html->loadHTML($response->getContent());
        $xpath = new \DOMXPath($html);
        $this->assertSame(1, $xpath->query('//dialog[@data-modal="project-settings" and not(@open)]//section[@id="project-settings"]')->length);
        $form = $xpath->query('//*[@id="project-settings"]//form[@id="project-edit-form"]')->item(0);
        $this->assertNotNull($form);
        foreach (['title', 'topic', 'keywords', 'discipline', 'year_from', 'year_to', 'target_papers'] as $field) {
            $this->assertSame((string) $project->{$field}, $xpath->query('.//input[@name="'.$field.'"]', $form)->item(0)->getAttribute('value'));
        }
        foreach (['research_question', 'description', 'objectives'] as $field) {
            $this->assertSame($project->{$field}, $xpath->query('.//textarea[@name="'.$field.'"]', $form)->item(0)->textContent);
        }
        $this->assertSame(0, $xpath->query('.//*[@name="research_mode"]', $form)->length);
        $this->assertSame(1, $xpath->query('.//select[@name="language"]/option[@value="en" and @selected]', $form)->length);
        $labels = array_map(fn (\DOMNode $node): string => trim(rtrim(trim($node->textContent), '*')), iterator_to_array($xpath->query('.//label', $form)));
        $this->assertSame(['Judul riset', 'Topik penelitian', 'Pertanyaan penelitian', 'Target jumlah artikel', 'Bahasa hasil', 'Kata kunci', 'Disiplin ilmu', 'Tahun publikasi mulai', 'Tahun publikasi akhir', 'Deskripsi', 'Tujuan penelitian'], $labels);
        $settings = $xpath->query('//dialog[@data-modal="project-settings"]')->item(0);
        $info = $xpath->query('//dialog[@data-modal="project-info" and not(@open)]')->item(0);
        $this->assertNotNull($info);
        $this->assertSame(0, $xpath->query('.//dl', $settings)->length);
        $this->assertSame(0, $xpath->query('.//button[normalize-space(.)="Tutup"]', $settings)->length);
        $this->assertSame(1, $xpath->query('.//button[@aria-haspopup="dialog" and contains(normalize-space(.), "Informasi proyek")]', $settings)->length);
        $this->assertSame(1, $xpath->query('.//h2[@id="project-info-heading"]', $info)->length);
        $this->assertSame(0, $xpath->query('ancestor::dialog', $info)->length);
        foreach (['Artikel dalam koleksi' => '2', 'Artikel dipilih' => '1', 'Dokumen PDF' => '1', 'Laporan tersimpan' => '1', 'Status proyek' => 'Draf', 'Dibuat' => $project->created_at->format('d M Y, H:i'), 'Terakhir diperbarui' => $project->updated_at->format('d M Y, H:i')] as $label => $value) {
            $this->assertSame(1, $xpath->query('.//dt[normalize-space(.)="'.$label.'"]/following-sibling::dd[normalize-space(.)="'.$value.'"]', $info)->length);
        }

        $project->update(['research_mode' => 'offline', 'language' => 'id', 'description' => null, 'discipline' => null, 'keywords' => null, 'objectives' => null, 'year_from' => null, 'year_to' => null]);
        $response = $this->get(route('projects.show', $project))->assertOk();
        $html = new \DOMDocument;
        @$html->loadHTML($response->getContent());
        $xpath = new \DOMXPath($html);
        $form = $xpath->query('//form[@id="project-edit-form"]')->item(0);
        foreach (['discipline', 'keywords', 'year_from', 'year_to'] as $field) {
            $this->assertSame('', $xpath->query('.//input[@name="'.$field.'"]', $form)->item(0)->getAttribute('value'));
        }
        foreach (['description', 'objectives'] as $field) {
            $this->assertSame('', trim($xpath->query('.//textarea[@name="'.$field.'"]', $form)->item(0)->textContent));
        }
        $this->assertSame(0, $xpath->query('.//*[@name="research_mode"]', $form)->length);
        $this->assertSame(1, $xpath->query('.//select[@name="language"]/option[@value="id" and @selected]', $form)->length);
    }
}
