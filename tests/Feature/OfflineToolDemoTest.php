<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\AnswerResearchQuestion;
use App\Livewire\ResearchChat;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class OfflineToolDemoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.local_tools_only' => false]);
        Http::preventStrayRequests();
        Queue::fake();
    }

    public function test_local_tools_are_only_accessible_inside_an_owned_project_chat(): void
    {
        $project = ResearchProject::factory()->create();
        $this->get('/demo/alat')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/demo/alat')->assertRedirect(route('dashboard'));
        Livewire::test(ResearchChat::class, ['project' => $project])->assertForbidden();
        $this->post(route('projects.chat.store', $project), [
            'question' => 'Tampilkan koleksi', 'localOnly' => true,
        ])->assertForbidden();
        $this->assertDatabaseCount('research_messages', 0);
        $this->assertDatabaseCount('tool_execution_logs', 0);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_recognized_commands_in_normal_chat_return_immediately_and_log_each_answer(): void
    {
        $project = ResearchProject::factory()->create();
        $project->papers()->attach(Paper::create(['title' => 'AI at school']));
        $chat = Livewire::actingAs($project->user)->test(ResearchChat::class, ['project' => $project])
            ->call('toggle')->assertSet('localOnly', false);

        foreach ([
            ['Normalisasi DOI https://doi.org/10.3389/FRAI.2025.1571527', 'normalize_doi', '10.3389/frai.2025.1571527'],
            ['Hitung jumlah artikel', 'count_project_papers', '1 artikel'],
            ['Tampilkan koleksi', 'list_project_papers', 'AI at school'],
            ['Cari artikel tentang sekolah', 'search_paper_titles', 'Tidak ada judul artikel'],
        ] as [$prompt, $tool, $expected]) {
            $chat->set('question', $prompt)->call('sendQuestion')->assertHasNoErrors()
                ->assertSet('question', '')->assertSee($expected)->assertSee($tool);
            $answer = $project->messages()->latest('id')->firstOrFail();
            $this->assertSame('assistant', $answer->role);
            $this->assertSame('completed', $answer->status);
            $this->assertStringContainsString($expected, $answer->content);
            $log = $answer->toolExecutionLogs()->sole();
            $this->assertSame($tool, $log->tool_name);
            $this->assertSame('completed', $log->status);
            $this->assertSame('local', $log->input_summary['mode']);
            $this->assertNotNull($log->duration_ms);
        }

        $this->assertDatabaseCount('chat_sessions', 1);
        $this->assertDatabaseCount('research_messages', 8);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_pdf_command_in_local_only_chat_links_to_the_source_page_after_reload(): void
    {
        $project = ResearchProject::factory()->create();
        $paper = Paper::create(['title' => 'Study of AI']);
        $project->papers()->attach($paper);
        $document = $project->documents()->create([
            'paper_id' => $paper->id, 'original_filename' => 'study.pdf', 'storage_path' => 'testing/study.pdf',
            'mime_type' => 'application/pdf', 'file_size' => 200, 'file_hash' => hash('sha256', 'pdf'), 'extraction_status' => 'indexed',
        ]);
        $chunk = $document->chunks()->create([
            'chunk_index' => 0, 'page_number' => 3, 'content' => 'Critical thinking was assessed with a rubric.',
        ]);
        $link = route('projects.evidence', [$project, $chunk]);

        Livewire::actingAs($project->user)->test(ResearchChat::class, ['project' => $project, 'floating' => false])
            ->set('localOnly', true)->set('question', 'Cari kata critical thinking dalam PDF')
            ->call('sendQuestion')->assertHasNoErrors()->assertSet('localOnly', true)
            ->assertSee('assessed with a rubric')->assertSee('halaman 3')->assertSee('href="'.$link.'"', false);

        $answer = $project->messages()->where('role', 'assistant')->sole();
        $this->assertSame($chunk->id, $answer->source_references[0]['chunk_id']);
        $this->assertSame($document->id, $answer->source_references[0]['document_id']);
        $this->assertSame(1, $answer->toolExecutionLogs()->sole()->result_summary['source_count']);
        $this->get(route('projects.chat.index', $project))->assertOk()
            ->assertSee('search_pdf_text')->assertSee('href="'.$link.'"', false);
        $this->get($link)->assertOk()->assertSee('Critical thinking was assessed with a rubric.');
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_local_only_validation_keeps_draft_and_never_sends_an_unknown_prompt_to_ai(): void
    {
        config(['ai.local_tools_only' => true]);
        $project = ResearchProject::factory()->create();
        $prompt = 'Cari artikel di OpenAlex';
        $tooLong = str_repeat('a', 501);
        $chat = Livewire::actingAs($project->user)->test(ResearchChat::class, ['project' => $project])
            ->call('toggle')->assertSet('localOnly', true)
            ->set('question', $tooLong)->call('sendQuestion')->assertHasErrors(['question' => 'max'])->assertSet('question', $tooLong)
            ->set('question', $prompt)->call('sendQuestion')->assertHasErrors('question')->assertSet('question', $prompt);
        $this->assertDatabaseCount('chat_sessions', 0);
        $this->assertDatabaseCount('research_messages', 0);
        $this->assertDatabaseCount('tool_execution_logs', 0);
        Queue::assertNothingPushed();
        Http::assertNothingSent();

        $chat->set('localOnly', false)->set('question', 'Apa metode penelitian ini?')
            ->call('sendQuestion')->assertHasNoErrors()->assertSet('question', '');
        Queue::assertPushed(AnswerResearchQuestion::class, 1);
        $this->assertSame('pending', $project->messages()->where('role', 'assistant')->sole()->status);
    }

    public function test_http_chat_obeys_the_same_local_commands_and_rejects_unknown_local_requests(): void
    {
        $project = ResearchProject::factory()->create();
        $url = route('projects.chat.store', $project);
        $this->actingAs($project->user)->post($url, ['question' => 'Hitung jumlah artikel'])
            ->assertRedirect(route('projects.chat.index', $project))->assertSessionHas('status', 'Alat lokal selesai dijalankan.');
        $this->post($url, ['question' => 'Rapikan DOI 10.1234/XYZ', 'localOnly' => '1'])->assertSessionHasNoErrors();
        $this->post($url, ['question' => 'Apa hasilnya?', 'localOnly' => '1'])->assertSessionHasErrors('question');
        $this->assertDatabaseCount('research_messages', 4);
        $this->assertDatabaseCount('tool_execution_logs', 2);
        $this->assertDatabaseHas('tool_execution_logs', ['tool_name' => 'normalize_doi', 'status' => 'completed']);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }
}
