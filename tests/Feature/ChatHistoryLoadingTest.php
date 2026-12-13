<?php

namespace Tests\Feature;

use App\Actions\AskResearchQuestion;
use App\Http\Controllers\ResearchChatController;
use App\Jobs\AnswerResearchQuestion;
use App\Livewire\ResearchChat;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\ResearchProject;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class ChatHistoryLoadingTest extends TestCase
{
    use RefreshDatabase;

    public function test_standalone_and_livewire_history_use_three_queries_for_one_or_fifty_messages(): void
    {
        $project = ResearchProject::factory()->create();
        $this->actingAs($project->user);
        $session = $project->chatSession()->create(['user_id' => $project->user_id, 'title' => $project->title]);
        $this->answer($session, 1);

        $this->assertHistoryQueries($project, 1);
        for ($number = 2; $number <= 50; $number++) {
            $this->answer($session, $number);
        }
        $this->assertHistoryQueries($project, 50);
    }

    public function test_history_renders_only_public_tool_metadata_without_lazy_loading_or_foreign_messages(): void
    {
        $project = ResearchProject::factory()->create();
        $answer = $this->answer($project->chatSession()->create(['user_id' => $project->user_id, 'title' => $project->title]), 1);
        $other = ResearchProject::factory()->for($project->user)->create();
        $foreign = $this->answer($other->chatSession()->create(['user_id' => $other->user_id, 'title' => $other->title]), 999);
        $foreign->logs()->create(['tool_name' => 'foreign-project-tool', 'status' => 'failed', 'duration_ms' => 9]);
        $answer->logs()->create(['tool_name' => '<script>tool</script>', 'status' => 'failed', 'duration_ms' => null]);
        $this->actingAs($project->user);
        Model::preventLazyLoading();
        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation): void {
            throw new LogicException('Lazy-loaded '.get_class($model).'::'.$relation);
        });

        try {
            $this->get(route('projects.chat.index', $project))->assertOk()
                ->assertSee('Aktivitas alat (2)')->assertSee('history-test-tool')->assertSee('17 ms')
                ->assertSee('&lt;script&gt;tool&lt;/script&gt;', false)->assertDontSee('<script>tool</script>', false)
                ->assertDontSee('private-input')->assertDontSee('private-result')->assertDontSee('private-error')
                ->assertDontSee('Jawaban uji 999')->assertDontSee('foreign-project-tool');
            Livewire::test(ResearchChat::class, ['project' => $project->fresh()])
                ->assertDontSee('Aktivitas alat')->call('toggle')
                ->assertSee('Aktivitas alat (2)')->assertSee('history-test-tool')
                ->assertDontSee('private-input')->assertDontSee('private-result')->assertDontSee('foreign-project-tool');
        } finally {
            Model::preventLazyLoading(false);
            Model::handleLazyLoadingViolationUsing(null);
        }

        $this->actingAs(User::factory()->create())->get(route('projects.chat.index', $project))->assertForbidden();
        Livewire::test(ResearchChat::class, ['project' => $project->fresh()])->assertForbidden();
    }

    public function test_both_histories_keep_the_latest_hundred_messages_in_chronological_order(): void
    {
        $project = ResearchProject::factory()->create();
        $session = $project->chatSession()->create(['user_id' => $project->user_id, 'title' => $project->title]);
        for ($number = 1; $number <= 101; $number++) {
            $this->answer($session, $number);
        }
        $this->actingAs($project->user)->get(route('projects.chat.index', $project))->assertOk()
            ->assertDontSee('Jawaban uji 001')->assertSeeInOrder(['Jawaban uji 002', 'Jawaban uji 101']);
        Livewire::test(ResearchChat::class, ['project' => $project->fresh()])->call('toggle')
            ->assertDontSee('Jawaban uji 001')->assertSeeInOrder(['Jawaban uji 002', 'Jawaban uji 101']);
    }

    public function test_real_questions_reuse_the_project_session_and_dispatch_canonical_assistant_messages(): void
    {
        Queue::fake();
        $project = ResearchProject::factory()->create();
        $ask = app(AskResearchQuestion::class);
        $ask($project, 'Pertanyaan pertama');
        $ask($project, 'Pertanyaan kedua');

        $this->assertSame(1, $project->chatSession()->count());
        $session = $project->chatSession()->firstOrFail();
        $this->assertSame($project->user_id, $session->user_id);
        $this->assertSame($project->title, $session->title);
        $messages = $session->messages()->orderBy('id')->get();
        $this->assertSame(['user', 'assistant', 'user', 'assistant'], $messages->pluck('role')->all());
        foreach ($messages as $message) {
            $this->assertSame(ChatMessage::class, get_class($message));
            $this->assertSame($project->id, $message->project_id);
            $this->assertSame($session->id, $message->chat_session_id);
        }
        Queue::assertPushed(AnswerResearchQuestion::class, 2);
        Queue::assertPushed(AnswerResearchQuestion::class, fn ($job) => $job->messageId === $messages[1]->id);
        Queue::assertPushed(AnswerResearchQuestion::class, fn ($job) => $job->messageId === $messages[3]->id);
    }

    private function assertHistoryQueries(ResearchProject $project, int $messageCount): void
    {
        foreach ([true, false] as $standalone) {
            $fresh = $project->fresh();
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                if ($standalone) {
                    $view = app(ResearchChatController::class)->index($fresh);
                    $history = $view->getData()['project'];
                } else {
                    $component = new ResearchChat;
                    $component->mount($fresh, false);
                    $component->render();
                    $history = $component->project;
                }
                $queries = DB::getQueryLog();
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }

            $this->assertCount(3, $queries, $standalone ? 'Standalone history query count' : 'Livewire history query count');
            $this->assertTrue($history->relationLoaded('chatSession'));
            $this->assertTrue($history->chatSession->relationLoaded('messages'));
            $this->assertCount($messageCount, $history->chatSession->messages);
            foreach ($history->chatSession->messages as $message) {
                $this->assertTrue($message->relationLoaded('toolExecutionLogs'));
                $this->assertCount(1, $message->toolExecutionLogs);
                $this->assertSame(['id', 'chat_message_id', 'tool_name', 'status', 'duration_ms'], array_keys($message->toolExecutionLogs->first()->getAttributes()));
            }
        }
    }

    private function answer(ChatSession $session, int $number): ChatMessage
    {
        $message = $session->messages()->create([
            'role' => 'assistant', 'content' => sprintf('Jawaban uji %03d', $number), 'status' => 'completed',
        ]);
        $message->logs()->create([
            'tool_name' => 'history-test-tool', 'status' => 'completed', 'duration_ms' => 17,
            'input_summary' => ['secret' => 'private-input'], 'result_summary' => ['secret' => 'private-result'],
            'error_message' => 'private-error',
        ]);

        return $message;
    }
}
