<?php

namespace Tests\Feature;

use App\Jobs\AnswerResearchQuestion;
use App\Livewire\ResearchChat;
use App\Models\ResearchProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class ResearchChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_popup_opens_and_minimizes_without_exposing_other_project_messages(): void
    {
        $owner = User::factory()->create();
        $project = ResearchProject::factory()->for($owner)->create();
        $other = ResearchProject::factory()->for($owner)->create();
        $project->messages()->create(['role' => 'user', 'content' => 'Pertanyaan proyek ini.', 'status' => 'completed']);
        $other->messages()->create(['role' => 'user', 'content' => 'Pesan proyek lain.', 'status' => 'completed']);

        Livewire::actingAs($owner)->test(ResearchChat::class, ['project' => $project])
            ->assertDontSee('Pertanyaan proyek ini.')
            ->call('toggle')->assertSet('open', true)->assertDispatched('research-chat-opened')
            ->assertSee('Pertanyaan proyek ini.')->assertDontSee('Pesan proyek lain.')
            ->set('question', 'Draf tetap ada')
            ->call('toggle')->assertSet('open', false)->assertDispatched('research-chat-closed')
            ->assertDontSee('Pertanyaan proyek ini.')
            ->call('toggle')->assertSet('question', 'Draf tetap ada')->assertSee('Pertanyaan proyek ini.');
    }

    public function test_popup_queues_answer_and_refreshes_it_without_redirecting(): void
    {
        Queue::fake();
        $project = ResearchProject::factory()->create();
        $chat = Livewire::actingAs($project->user)->test(ResearchChat::class, ['project' => $project])
            ->call('toggle')->set('question', 'Apa metode dalam sumber?')
            ->call('sendQuestion')->assertHasNoErrors()->assertNoRedirect()
            ->assertSet('open', true)->assertSet('question', '')
            ->assertSee('Apa metode dalam sumber?')->assertSee('Sedang menyiapkan jawaban');

        $answer = $project->messages()->where('role', 'assistant')->firstOrFail();
        $this->assertSame('pending', $answer->status);
        $this->assertSame(2, $project->messages()->count());
        Queue::assertPushed(AnswerResearchQuestion::class, fn ($job) => $job->messageId === $answer->id && $job->question === 'Apa metode dalam sumber?');

        $answer->update(['content' => 'Temuan dari sumber proyek.', 'status' => 'completed', 'evidence_status' => 'insufficient_evidence']);
        $chat->call('$refresh')->assertSee('Temuan dari sumber proyek.')->assertDontSee('Sedang menyiapkan jawaban');
    }

    public function test_invalid_and_rate_limited_questions_preserve_draft_without_queuing_jobs(): void
    {
        Queue::fake();
        $project = ResearchProject::factory()->create();
        $chat = Livewire::actingAs($project->user)->test(ResearchChat::class, ['project' => $project])
            ->call('toggle')->set('question', '')->call('sendQuestion')->assertHasErrors(['question' => 'required'])
            ->set('question', str_repeat('x', 4001))->call('sendQuestion')->assertHasErrors(['question' => 'max']);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            RateLimiter::hit('research-chat:'.$project->user_id, 60);
        }
        $chat->set('question', 'Pertanyaan yang masih tersimpan')->call('sendQuestion')
            ->assertHasErrors('question')->assertSet('question', 'Pertanyaan yang masih tersimpan')
            ->assertSee('Terlalu banyak pertanyaan');
        $this->assertSame(0, $project->messages()->count());
        Queue::assertNothingPushed();
    }

    public function test_popup_rechecks_authorization_when_sending_and_refreshing(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $project = ResearchProject::factory()->for($owner)->create();
        Livewire::actingAs($other)->test(ResearchChat::class, ['project' => $project])->assertForbidden();

        $chat = Livewire::actingAs($owner)->test(ResearchChat::class, ['project' => $project])->call('toggle')->set('question', 'Tidak boleh tersimpan');
        $viewer = Livewire::test(ResearchChat::class, ['project' => $project])->call('toggle');
        $project->update(['user_id' => $other->id]);
        $chat->call('sendQuestion')->assertForbidden();
        $viewer->call('$refresh')->assertForbidden();
        $this->assertSame(0, $project->messages()->count());
        Queue::assertNothingPushed();
    }

    public function test_source_links_and_failures_remain_visible_and_invalidated_sources_are_hidden(): void
    {
        $project = ResearchProject::factory()->create();
        $answer = $project->messages()->create([
            'role' => 'assistant', 'content' => '<script>alert("test")</script>', 'status' => 'completed',
            'evidence_status' => 'supported', 'source_references' => [['chunk_id' => 123, 'title' => 'Artikel pendukung', 'page_number' => 4]],
        ]);
        $chat = Livewire::actingAs($project->user)->test(ResearchChat::class, ['project' => $project])->call('toggle')
            ->assertSee('Artikel pendukung')->assertSee('halaman 4')
            ->assertSee('href="'.route('projects.evidence', [$project, 123]).'"', false)
            ->assertSee('&lt;script&gt;alert', false)->assertDontSee('<script>alert', false);

        $answer->update(['evidence_status' => 'needs_human_review', 'error_message' => 'Dokumen sumber berubah.']);
        $chat->call('$refresh')->assertSee('Dokumen sumber berubah.')
            ->assertDontSee('href="'.route('projects.evidence', [$project, 123]).'"', false);
        $answer->update(['status' => 'failed', 'evidence_status' => null, 'error_message' => 'Permintaan Ollama lokal gagal (HTTP 504).']);
        $chat->call('$refresh')->assertSee('Permintaan Ollama lokal gagal (HTTP 504).');
    }
}
