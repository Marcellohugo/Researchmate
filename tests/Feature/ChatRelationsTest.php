<?php

namespace Tests\Feature;

use App\Models\AgentStep;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\ResearchMessage;
use App\Models\ResearchProject;
use App\Models\ToolExecutionLog;
use App\Models\User;
use Database\Seeders\ChatRelationsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ChatRelationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_backfills_sessions_without_changing_legacy_message_data(): void
    {
        $project = ResearchProject::factory()->create();
        $emptyProject = ResearchProject::factory()->create();
        $migration = require database_path('migrations/2026_11_02_000001_add_chat_sessions_and_tool_execution_logs.php');
        $migration->down();
        $id = DB::table('research_messages')->insertGetId([
            'project_id' => $project->id,
            'role' => 'assistant',
            'content' => 'Jawaban historis tetap utuh.',
            'source_references' => json_encode([['document_id' => 42, 'chunk_id' => 5]], JSON_THROW_ON_ERROR),
            'status' => 'completed',
            'evidence_status' => 'needs_human_review',
            'error_message' => 'Catatan lama',
            'created_at' => '2026-10-01 01:02:03',
            'updated_at' => '2026-10-02 04:05:06',
        ]);
        $before = (array) DB::table('research_messages')->find($id);

        $migration->up();

        $after = (array) DB::table('research_messages')->find($id);
        $this->assertSame($before, Arr::except($after, ['chat_session_id']));
        $session = ChatSession::query()->findOrFail($after['chat_session_id']);
        $this->assertSame($project->id, $session->project_id);
        $this->assertSame($project->user_id, $session->user_id);
        $this->assertSame($id, $session->messages()->sole()->id);
        $this->assertSame($emptyProject->user_id, $emptyProject->chatSession()->sole()->user_id);
        $this->assertDatabaseCount('chat_sessions', 2);
    }

    public function test_legacy_creation_reuses_the_correct_default_session_and_canonical_morph_type(): void
    {
        $project = ResearchProject::factory()->create();
        $first = $project->messages()->create(['role' => 'user', 'content' => 'Pertanyaan lama.']);
        $second = ResearchMessage::query()->create(['project_id' => $project->id, 'role' => 'assistant', 'content' => 'Jawaban lama.']);
        $log = $second->logs()->create(['tool_name' => 'retrieve_evidence']);

        $this->assertInstanceOf(ResearchMessage::class, $first);
        $this->assertSame($first->chat_session_id, $second->chat_session_id);
        $this->assertSame($project->user_id, $first->chatSession->user_id);
        $this->assertSame(ChatMessage::class, $log->loggable_type);
        $this->assertTrue($second->toolExecutionLogs()->sole()->is($log));
        $this->assertSame(2, $project->chatSession->messages()->count());
        $this->assertDatabaseCount('chat_sessions', 1);
    }

    public function test_nested_factories_keep_user_project_session_message_and_log_coherent(): void
    {
        $user = User::factory()->has(
            ChatSession::factory()->has(
                ChatMessage::factory()->has(ToolExecutionLog::factory(), 'toolExecutionLogs'),
                'messages',
            ),
            'chatSessions',
        )->create();
        $session = $user->chatSessions()->sole();
        $message = $session->messages()->sole();
        $log = $message->toolExecutionLogs()->sole();

        $this->assertSame($user->id, $session->project->user_id);
        $this->assertSame($session->project_id, $message->project_id);
        $this->assertSame($message->id, $log->chat_message_id);
        $this->assertTrue($log->loggable->is($message));
        $this->assertSame(['synthetic' => true], $log->input_summary);
    }

    public function test_both_actual_loggable_models_resolve_and_have_cascading_foreign_keys(): void
    {
        $message = ChatMessage::factory()->create();
        $step = AgentStep::factory()->create(['run_id' => $message->project->runs()->create()->id]);
        $chatLog = ToolExecutionLog::factory()->for($message, 'loggable')->create();
        $agentLog = ToolExecutionLog::factory()->for($step, 'loggable')->create();

        $this->assertInstanceOf(ChatMessage::class, $chatLog->loggable);
        $this->assertInstanceOf(AgentStep::class, $agentLog->loggable);
        $this->assertTrue($chatLog->chatMessage->is($message));
        $this->assertTrue($agentLog->agentStep->is($step));
        $this->assertNull($chatLog->agent_step_id);
        $this->assertNull($agentLog->chat_message_id);
        $this->assertTrue($message->logs()->sole()->is($chatLog));
        $this->assertTrue($step->logs()->sole()->is($agentLog));

        $step->run->delete();
        $this->assertModelMissing($agentLog);
        $this->assertModelExists($chatLog);
        $message->chatSession->delete();
        $this->assertModelMissing($message);
        $this->assertModelMissing($chatLog);
        $this->assertModelExists($message->project);
    }

    public function test_deleting_a_user_cascades_through_sessions_messages_and_both_log_types(): void
    {
        $message = ChatMessage::factory()->create();
        $project = $message->project;
        $session = $message->chatSession;
        $step = AgentStep::factory()->create(['run_id' => $project->runs()->create()->id]);
        $chatLog = ToolExecutionLog::factory()->for($message, 'loggable')->create();
        $agentLog = ToolExecutionLog::factory()->for($step, 'loggable')->create();

        $project->user->delete();

        foreach ([$project, $session, $message, $step, $chatLog, $agentLog] as $model) {
            $this->assertModelMissing($model);
        }
    }

    public function test_sessions_reject_a_user_who_does_not_own_the_project(): void
    {
        $project = ResearchProject::factory()->create();
        $other = User::factory()->create();

        $this->expectException(ValidationException::class);
        ChatSession::query()->create(['project_id' => $project->id, 'user_id' => $other->id, 'title' => 'Tidak sah']);
    }

    public function test_messages_reject_a_session_from_another_owners_project(): void
    {
        $project = ResearchProject::factory()->create();
        $otherSession = ChatSession::factory()->create();

        $this->expectException(ValidationException::class);
        $project->messages()->create(['chat_session_id' => $otherSession->id, 'role' => 'user', 'content' => 'Tidak sah']);
    }

    public function test_logs_reject_a_message_foreign_key_that_does_not_match_the_morph_owner(): void
    {
        $message = ChatMessage::factory()->create();
        $otherMessage = ChatMessage::factory()->create();

        $this->expectException(ValidationException::class);
        $message->logs()->create(['chat_message_id' => $otherMessage->id, 'tool_name' => 'retrieve_evidence']);
    }

    public function test_opt_in_seeder_adds_only_its_own_synthetic_relational_tree(): void
    {
        $existing = ChatMessage::factory()->create(['content' => 'Data pengguna tetap.']);

        $this->seed(ChatRelationsSeeder::class);

        $this->assertSame('Data pengguna tetap.', $existing->fresh()->content);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('research_projects', 2);
        $this->assertDatabaseCount('chat_sessions', 2);
        $this->assertDatabaseCount('research_messages', 2);
        $this->assertDatabaseCount('tool_execution_logs', 2);
    }
}
