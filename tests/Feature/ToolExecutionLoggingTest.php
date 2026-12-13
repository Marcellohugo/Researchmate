<?php

namespace Tests\Feature;

use App\Agents\DiscoveryAgent;
use App\Jobs\AnswerResearchQuestion;
use App\Models\AgentStep;
use App\Models\ChatMessage;
use App\Models\ResearchProject;
use App\Models\ToolExecutionLog;
use App\Services\AI\AgentContext;
use App\Services\AI\OllamaService;
use App\Services\AI\ToolRegistry;
use App\Services\Documents\RetrievalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class ToolExecutionLoggingTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_workflow_tool_records_a_safe_polymorphic_log_and_cascades_with_its_run(): void
    {
        $project = ResearchProject::factory()->create();
        $run = $project->runs()->create();
        $result = app(ToolRegistry::class)->execute(app(DiscoveryAgent::class), 'normalize_doi', ['doi' => '10.1234/PRIVATE'], new AgentContext($project, $run));
        $this->assertSame(['doi' => '10.1234/private'], $result);
        $log = ToolExecutionLog::query()->sole();
        $this->assertSame('normalize_doi', $log->tool_name);
        $this->assertSame('completed', $log->status);
        $this->assertInstanceOf(AgentStep::class, $log->loggable);
        $this->assertSame($log->agent_step_id, $log->loggable->id);
        $this->assertNull($log->chat_message_id);
        $this->assertEquals(['argument_names' => ['doi']], $log->input_summary);
        $this->assertStringNotContainsString('PRIVATE', json_encode($log->getAttributes()));
        $this->assertGreaterThanOrEqual(0, $log->duration_ms);
        $run->delete();
        $this->assertDatabaseCount('tool_execution_logs', 0);
    }

    public function test_chat_retrieval_is_logged_without_storing_question_or_generating_without_evidence(): void
    {
        $message = $this->message();
        $retrieval = $this->mock(RetrievalService::class);
        $retrieval->shouldReceive('retrieve')->once()->andReturn([]);
        $ai = $this->mock(OllamaService::class);
        $ai->shouldNotReceive('structuredChat');

        (new AnswerResearchQuestion($message->id, 'Pertanyaan privat'))->handle($retrieval, $ai);

        $log = $message->toolExecutionLogs()->sole();
        $this->assertSame('retrieve_document_chunks', $log->tool_name);
        $this->assertSame('completed', $log->status);
        $this->assertInstanceOf(ChatMessage::class, $log->loggable);
        $this->assertSame($message->id, $log->loggable->id);
        $this->assertEquals(['chunk_count' => 0], $log->result_summary);
        $this->assertStringNotContainsString('Pertanyaan privat', json_encode($log->toArray()));
        $this->assertSame('completed', $message->fresh()->status);
    }

    public function test_generation_failure_is_logged_without_exposing_exception_details(): void
    {
        $message = $this->message();
        $retrieval = $this->mock(RetrievalService::class);
        $retrieval->shouldReceive('retrieve')->once()->andReturn([['chunk_id' => 1, 'content' => 'Sumber privat']]);
        $ai = $this->mock(OllamaService::class);
        $ai->shouldReceive('structuredChat')->once()->andThrow(new RuntimeException('private-api-token'));
        try {
            (new AnswerResearchQuestion($message->id, 'Pertanyaan privat'))->handle($retrieval, $ai);
            $this->fail('Kegagalan model harus diteruskan ke antrean.');
        } catch (RuntimeException $exception) {
            $this->assertSame('private-api-token', $exception->getMessage());
        }
        $logs = $message->toolExecutionLogs()->orderBy('id')->get();
        $this->assertSame(['retrieve_document_chunks', 'generate_research_answer'], $logs->pluck('tool_name')->all());
        $this->assertSame(['completed', 'failed'], $logs->pluck('status')->all());
        $this->assertSame('Pemanggilan alat gagal.', $logs[1]->error_message);
        $this->assertStringNotContainsString('private-api-token', $logs->toJson());
        $this->assertStringNotContainsString('Sumber privat', $logs->toJson());
    }

    private function message(): ChatMessage
    {
        $project = ResearchProject::factory()->create();

        return ChatMessage::query()->create(['project_id' => $project->id, 'role' => 'assistant', 'content' => '', 'status' => 'pending']);
    }
}
