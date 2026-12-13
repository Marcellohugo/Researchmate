<?php

namespace Tests\Feature;

use App\Agents\DiscoveryAgent;
use App\Jobs\AnswerResearchQuestion;
use App\Jobs\RunResearchWorkflow;
use App\Models\AgentStep;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Models\ResearchRun;
use App\Services\AI\AgentContext;
use App\Services\AI\OllamaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** Memeriksa OllamaServiceTest melalui kondisi awal, aksi yang dijalankan, serta assertion hasil dan efek samping. */
class OllamaServiceTest extends TestCase
{
    use RefreshDatabase;

    // Siapkan ulang aplikasi dan fake/prasyarat fitur untuk setiap test setelah setup induk.
    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.chat_model' => 'qwen3.5:2b', 'ai.embed_model' => 'qwen3-embedding:0.6b', 'ai.ollama_url' => 'http://127.0.0.1:11434', 'ai.max_retries' => 1]);
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::preventStrayRequests();
    }

    public function test_local_chat_and_embedding_need_no_token_and_schema_repair_is_preserved(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake([
            OllamaService::ENDPOINT => Http::sequence()
                ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => '{"status":42}']]]])
                ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => '{"status":"siap"}']]]]),
            OllamaService::EMBEDDINGS_ENDPOINT => Http::response(['data' => [['index' => 0, 'embedding' => [1, 2, 3]]]]),
        ]);
        $schema = ['type' => 'object', 'required' => ['status'], 'additionalProperties' => false, 'properties' => ['status' => ['type' => 'string']]];
        $ai = app(OllamaService::class);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame(['status' => 'siap'], $ai->structuredChat([['role' => 'user', 'content' => 'Siap?']], $schema));
        $this->assertSame([1.0, 2.0, 3.0], $ai->generateEmbedding('Sumber lokal'));
        Http::assertSent(fn (Request $request) => $request->url() === OllamaService::ENDPOINT
            && ! $request->hasHeader('Authorization') && $request['model'] === 'qwen3.5:2b'
            && $request['stream'] === false && $request['reasoning_effort'] === 'none'
            && $request['response_format']['json_schema']['schema'] === $schema);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        Http::assertSent(fn (Request $request) => $request->url() === OllamaService::EMBEDDINGS_ENDPOINT && ! $request->hasHeader('Authorization') && $request['model'] === config('ai.embed_model'));
        Http::assertSentCount(3);
    }

    public function test_schema_grammar_failure_retries_same_request_as_json_object_and_validates_result(): void
    {
        Http::fake([OllamaService::ENDPOINT => Http::sequence()
            ->push(['error' => ['type' => 'invalid_request_error', 'message' => 'Failed to initialize samplers: failed to parse grammar']], 400)
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => '{"status":"siap"}']]]]),
        ]);
        $schema = ['type' => 'object', 'required' => ['status'], 'additionalProperties' => false, 'properties' => ['status' => ['type' => 'string']]];

        $this->assertSame(['status' => 'siap'], app(OllamaService::class)->structuredChat([['role' => 'user', 'content' => 'Siap?']], $schema));

        Http::assertSentCount(2);
        $requests = Http::recorded()->all();
        $first = $requests[0][0]->data();
        $this->assertSame($schema, $first['response_format']['json_schema']['schema']);
        $this->assertStringContainsString(json_encode($schema, JSON_THROW_ON_ERROR), $first['messages'][0]['content']);
        $first['response_format'] = ['type' => 'json_object'];
        $this->assertSame($first, $requests[1][0]->data());
        $this->assertFalse($requests[1][0]->hasHeader('Authorization'));
    }

    #[DataProvider('invalidStructuredResults')]
    public function test_grammar_fallback_rejects_invalid_json_and_schema_at_retry_limit(string $content): void
    {
        $sequence = Http::sequence();
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $sequence->push(['error' => ['type' => 'invalid_request_error', 'message' => 'Failed to initialize samplers: failed to parse grammar']], 400)
                ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => $content]]]]);
        }
        Http::fake([OllamaService::ENDPOINT => $sequence]);
        $schema = ['type' => 'object', 'required' => ['status'], 'additionalProperties' => false, 'properties' => ['status' => ['type' => 'string']]];

        try {
            app(OllamaService::class)->structuredChat([], $schema);
            $this->fail('Fallback tidak boleh melewati validasi JSON dan skema.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('batas percobaan', $exception->getMessage());
        }
        Http::assertSentCount(4);
    }

    public static function invalidStructuredResults(): array
    {
        return [['bukan JSON'], ['{"status":42}']];
    }

    #[DataProvider('nonGrammarFailures')]
    public function test_other_gateway_errors_do_not_trigger_schema_fallback(int $status, string $type, string $message): void
    {
        Http::fake([OllamaService::ENDPOINT => Http::response(['error' => ['type' => $type, 'message' => $message.' test-secret']], $status)]);
        try {
            app(OllamaService::class)->structuredChat([], ['type' => 'object']);
            $this->fail('Kegagalan selain grammar harus langsung ditolak.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('HTTP '.$status, $exception->getMessage());
            $this->assertStringNotContainsString('test-secret', $exception->getMessage());
            $this->assertStringNotContainsString($message, $exception->getMessage());
        }
        Http::assertSentCount(1);
    }

    public static function nonGrammarFailures(): array
    {
        $grammar = 'Failed to initialize samplers: failed to parse grammar';

        return [
            [400, 'invalid_request_error', 'Parameter tidak didukung'],
            [400, 'other_error', $grammar],
            [401, 'invalid_request_error', $grammar],
            [429, 'invalid_request_error', $grammar],
            [500, 'invalid_request_error', $grammar],
        ];
    }

    public function test_grammar_error_without_structured_schema_does_not_retry(): void
    {
        Http::fake([OllamaService::ENDPOINT => Http::response(['error' => ['type' => 'invalid_request_error', 'message' => 'Failed to initialize samplers: failed to parse grammar']], 400)]);
        try {
            app(OllamaService::class)->chat([]);
            $this->fail('Percakapan biasa tidak boleh memakai fallback skema.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('HTTP 400', $exception->getMessage());
        }
        Http::assertSentCount(1);
    }

    #[DataProvider('emptyAssistantContents')]
    public function test_empty_chat_without_tool_calls_is_rejected(?string $content): void
    {
        Http::fake([OllamaService::ENDPOINT => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => $content]]]])]);

        $this->expectExceptionMessage('jawaban kosong atau tidak valid. Coba lagi');
        app(OllamaService::class)->chat([['role' => 'user', 'content' => 'Siap?']]);
    }

    #[DataProvider('emptyAssistantContents')]
    public function test_health_check_rejects_empty_chat_response(?string $content): void
    {
        Http::fake([
            OllamaService::MODELS_ENDPOINT => Http::response(['data' => [['id' => config('ai.embed_model')], ['id' => config('ai.chat_model')]]]),
            OllamaService::ENDPOINT => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => $content]]]]),
        ]);

        $status = app(OllamaService::class)->checkConnection();

        $this->assertFalse($status['connected']);
        $this->assertStringContainsString('jawaban kosong atau tidak valid', $status['message']);
        Http::assertSentCount(2);
    }

    public static function emptyAssistantContents(): array
    {
        return [[''], [" \n\t"], [null]];
    }

    #[DataProvider('emptyAssistantContents')]
    // Skenario: Percakapan alat mempertahankan ID panggilan dan serialisasi arguments.
    public function test_discovery_round_trip_preserves_tool_id_and_serializes_arguments(?string $content): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'offline']);
        $run = ResearchRun::query()->create(['project_id' => $project->id, 'status' => 'discovering', 'workflow_state' => []]);
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake([OllamaService::ENDPOINT => Http::sequence()
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => $content, 'tool_calls' => [
                ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'search_project_documents', 'arguments' => '{"query":"AI mahasiswa"}']],
            ]]]]])
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => '{"discovered_paper_ids":[],"ranking_notes":"Tidak ada sumber.","missing_metadata":[]}']]]]),
        ]);
        $result = app(DiscoveryAgent::class)->execute(new AgentContext($project, $run, []));
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame([], $result->output['discovered_paper_ids']);
        $this->assertSame(1, $run->fresh()->workflow_state['tool_call_count']);
        Http::assertSent(function (Request $request): bool {
            $messages = $request['messages'];
            $tool = collect($messages)->firstWhere('role', 'tool');
            $assistant = collect($messages)->firstWhere('role', 'assistant');

            return $tool !== null && $tool['tool_call_id'] === 'call_1' && ! isset($tool['tool_name'])
                && $assistant['tool_calls'][0]['function']['arguments'] === '{"query":"AI mahasiswa"}';
        });
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        Http::assertSentCount(2);
    }

    public function test_discovery_retry_reuses_completed_search_after_gateway_timeout(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'offline']);
        $paper = Paper::query()->create(['title' => 'AI mahasiswa', 'abstract' => 'Penelitian AI pada mahasiswa.']);
        $project->papers()->attach($paper->id);
        $project->documents()->create([
            'paper_id' => $paper->id, 'original_filename' => 'sumber.pdf', 'storage_path' => 'test/sumber.pdf',
            'mime_type' => 'application/pdf', 'file_size' => 10, 'file_hash' => hash('sha256', 'sumber'), 'extraction_status' => 'indexed',
        ]);
        $run = $project->runs()->create(['status' => 'discovering', 'workflow_state' => []]);
        Http::fake([OllamaService::ENDPOINT => Http::sequence()
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [
                ['id' => 'call_search', 'type' => 'function', 'function' => ['name' => 'search_project_documents', 'arguments' => '{"query":"AI mahasiswa"}']],
            ]]]]])
            ->push([], 504)
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => json_encode(['discovered_paper_ids' => [$paper->id], 'ranking_notes' => 'Sumber tersedia.', 'missing_metadata' => []], JSON_THROW_ON_ERROR)]]]]),
        ]);
        $agent = app(DiscoveryAgent::class);
        $context = new AgentContext($project, $run, []);

        try {
            $agent->execute($context);
            $this->fail('Timeout gateway harus diteruskan.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('HTTP 504', $exception->getMessage());
        }

        $this->assertSame([$paper->id], $agent->execute($context)->output['discovered_paper_ids']);
        $this->assertSame(1, $run->fresh()->workflow_state['tool_call_count']);
        $this->assertDatabaseCount('agent_steps', 1);
        $this->assertDatabaseHas('agent_steps', ['run_id' => $run->id, 'agent_name' => 'discovery', 'status' => 'completed']);
        Http::assertSentCount(3);
        $retry = Http::recorded()->last()[0]->data();
        $this->assertArrayNotHasKey('tools', $retry);
        $this->assertStringContainsString($paper->title, $retry['messages'][2]['content']);
    }

    public function test_discovery_reuses_online_checkpoint_and_keeps_project_and_year_filtering(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'online', 'year_from' => 2020, 'year_to' => 2026]);
        $valid = Paper::query()->create(['title' => 'Sumber dalam rentang', 'publication_year' => 2024]);
        $old = Paper::query()->create(['title' => 'Sumber di luar rentang', 'publication_year' => 2015]);
        $foreign = Paper::query()->create(['title' => 'Sumber proyek lain', 'publication_year' => 2024]);
        $project->papers()->attach([$valid->id, $old->id]);
        $run = $project->runs()->create(['status' => 'discovering', 'workflow_state' => ['tool_call_count' => 1]]);
        AgentStep::query()->create(['run_id' => $run->id, 'agent_name' => 'discovery', 'step_name' => 'tool:search_openalex:saved', 'status' => 'completed', 'output_payload' => ['paper_ids' => [$valid->id, $old->id]]]);
        Http::fake([OllamaService::ENDPOINT => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => json_encode(['discovered_paper_ids' => [$valid->id], 'ranking_notes' => 'Sumber tersedia.', 'missing_metadata' => []], JSON_THROW_ON_ERROR)]]]])]);

        $this->assertSame([$valid->id], app(DiscoveryAgent::class)->execute(new AgentContext($project, $run, []))->output['discovered_paper_ids']);

        Http::assertSentCount(1);
        $payload = Http::recorded()->first()[0]->data();
        $this->assertArrayNotHasKey('tools', $payload);
        $sources = $payload['messages'][2]['content'];
        $this->assertStringContainsString($valid->title, $sources);
        $this->assertStringNotContainsString($old->title, $sources);
        $this->assertStringNotContainsString($foreign->title, $sources);
        $this->assertSame(1, $run->fresh()->workflow_state['tool_call_count']);
    }

    public function test_discovery_tool_history_contains_only_executed_calls(): void
    {
        $project = ResearchProject::factory()->create(['research_mode' => 'offline']);
        $run = $project->runs()->create(['status' => 'discovering', 'workflow_state' => []]);
        $calls = array_map(fn (int $index): array => ['id' => 'call_'.$index, 'type' => 'function', 'function' => ['name' => 'search_project_documents', 'arguments' => '{"query":"AI"}']], range(1, 5));
        Http::fake([OllamaService::ENDPOINT => Http::sequence()
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => $calls]]]])
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => '{"discovered_paper_ids":[],"ranking_notes":"Tidak ada sumber.","missing_metadata":[]}']]]]),
        ]);

        app(DiscoveryAgent::class)->execute(new AgentContext($project, $run, []));

        $messages = Http::recorded()->last()[0]['messages'];
        $assistant = collect($messages)->firstWhere('role', 'assistant');
        $responses = collect($messages)->where('role', 'tool')->pluck('tool_call_id')->all();
        $this->assertSame(['call_1', 'call_2', 'call_3', 'call_4'], array_column($assistant['tool_calls'], 'id'));
        $this->assertSame(array_column($assistant['tool_calls'], 'id'), $responses);
        $this->assertSame(4, $run->fresh()->workflow_state['tool_call_count']);
        $this->assertDatabaseCount('agent_steps', 4);
        Http::assertSentCount(2);
    }

    #[DataProvider('invalidLocalUrls')]
    public function test_non_local_or_ambiguous_url_is_rejected_before_network_access(string $url): void
    {
        config(['ai.ollama_url' => $url]);
        try {
            app(OllamaService::class)->chat([]);
            $this->fail('Alamat nonlokal atau ambigu harus ditolak.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('OLLAMA_URL harus menunjuk ke layanan lokal', $exception->getMessage());
        }
        Http::assertNothingSent();
    }

    public static function invalidLocalUrls(): array
    {
        return array_map(fn (string $url): array => [$url], [
            '', 'https://remote.example', 'https://ollama.com', 'http://localhost.remote.example:11434',
            'ftp://localhost:11434', 'http://user@localhost:11434', 'http://user:pass@localhost:11434',
            'http://localhost:11434/v1', 'http://localhost:11434?host=remote', 'http://localhost:11434#fragment',
        ]);
    }

    #[DataProvider('validLocalUrls')]
    public function test_configured_local_url_is_used_for_all_endpoints(string $url): void
    {
        config(['ai.ollama_url' => $url]);
        $base = rtrim($url, '/');
        Http::fake([
            $base.'/v1/models' => Http::response(['data' => []]),
            $base.'/v1/chat/completions' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => 'siap']]]]),
            $base.'/v1/embeddings' => Http::response(['data' => [['index' => 0, 'embedding' => [1, 2]]]]),
        ]);
        $ai = app(OllamaService::class);
        $this->assertSame([], $ai->listModels());
        $this->assertSame('siap', $ai->chat([])['content']);
        $this->assertSame([1.0, 2.0], $ai->generateEmbedding('Sumber lokal'));
        Http::assertSentCount(3);
        Http::assertNotSent(fn (Request $request) => ! str_starts_with($request->url(), $base.'/v1/') || $request->hasHeader('Authorization'));
    }

    public static function validLocalUrls(): array
    {
        return array_map(fn (string $url): array => [$url], [
            'http://localhost:11434/', 'http://127.0.0.1:11434', 'http://[::1]:11434',
            'http://host.docker.internal:11434', 'http://ollama:11434',
        ]);
    }

    public function test_truncated_chat_is_rejected(): void
    {
        Http::fake([OllamaService::ENDPOINT => Http::response(['choices' => [[
            'finish_reason' => 'length', 'message' => ['role' => 'assistant', 'content' => 'Jawaban belum selesai'],
        ]]])]);
        $this->expectExceptionMessage('Jawaban Qwen terpotong');
        app(OllamaService::class)->chat([]);
    }

    #[DataProvider('gatewayFailures')]
    // Skenario: Error HTTP aman tanpa redirect atau retry jaringan tersembunyi.
    public function test_gateway_errors_are_safe_and_do_not_redirect_or_retry(int $status, string $hint): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake([OllamaService::ENDPOINT => Http::response(['error' => 'test-secret'], $status, ['Location' => 'https://other.example'])]);
        try {
            app(OllamaService::class)->chat([]);
            $this->fail('Kegagalan gateway harus ditolak.');
        } catch (RuntimeException $exception) {
            // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
            $this->assertStringContainsString('HTTP '.$status, $exception->getMessage());
            $this->assertStringContainsString($hint, $exception->getMessage());
            $this->assertStringNotContainsString('test-secret', $exception->getMessage());
        }
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        Http::assertSentCount(1);
    }

    // Data provider mencakup status HTTP gagal yang harus ditangani tanpa redirect/retry tersembunyi.
    public static function gatewayFailures(): array
    {
        return [
            [401, 'Periksa izin akses ke layanan Ollama lokal.'],
            [404, 'pasang model chat dan embedding dengan ollama pull'],
            [429, 'Ollama sedang sibuk'],
            [302, 'Periksa model terpasang dan layanan Ollama lokal.'],
            [500, 'Periksa model terpasang dan layanan Ollama lokal.'],
            [408, 'Waktu tunggu Ollama habis'],
            [504, 'Waktu tunggu Ollama habis'],
            [502, 'Layanan Ollama tidak tersedia'],
            [503, 'Ollama sedang sibuk'],
        ];
    }

    public function test_gateway_jobs_wait_before_retrying_instead_of_retrying_immediately(): void
    {
        $this->assertSame([60, 120], (new RunResearchWorkflow(1))->backoff());
        $this->assertSame([60, 120], (new AnswerResearchQuestion(1, 'Apa temuannya?'))->backoff());
    }

    // Skenario: Embedding dipulihkan ke urutan input dan vektor invalid ditolak.
    public function test_embeddings_restore_input_order_and_reject_invalid_vectors(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake([OllamaService::EMBEDDINGS_ENDPOINT => Http::sequence()
            ->push(['data' => [['index' => 1, 'embedding' => [4, 5]], ['index' => 0, 'embedding' => [1, 2]]]])
            ->push(['data' => [['index' => 0, 'embedding' => [0, 0]]]]),
        ]);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame([[1.0, 2.0], [4.0, 5.0]], app(OllamaService::class)->generateEmbeddings(['a', 'b']));
        $this->expectExceptionMessage('bernilai nol');
        app(OllamaService::class)->generateEmbedding('a');
    }

    #[DataProvider('invalidEmbeddings')]
    // Skenario: Respons embedding dengan struktur/indeks/nilai tidak sah ditolak.
    public function test_invalid_embedding_response_is_rejected(array $data): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake([OllamaService::EMBEDDINGS_ENDPOINT => Http::response(['data' => $data])]);
        // Kegagalan berikut diharapkan; test lulus bila exception yang ditentukan muncul.
        $this->expectException(RuntimeException::class);
        app(OllamaService::class)->generateEmbeddings(['a', 'b']);
    }

    // Data provider memasok respons embedding rusak untuk memeriksa batas kepercayaan gateway.
    public static function invalidEmbeddings(): array
    {
        return [
            [[['index' => 0, 'embedding' => [1, 2]]]],
            [[['index' => 0, 'embedding' => [1]], ['index' => 0, 'embedding' => [2]]]],
            [[['index' => 0, 'embedding' => [1]], ['index' => 1, 'embedding' => [1, 2]]]],
            [[['index' => 0, 'embedding' => ['invalid']], ['index' => 1, 'embedding' => [1]]]],
        ];
    }

    // Skenario: Batas perbaikan JSON dan kegagalan koneksi dilaporkan.
    public function test_schema_retry_limit_and_gateway_connection_failure_are_reported(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake([OllamaService::ENDPOINT => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => 'invalid']]]])]);
        try {
            app(OllamaService::class)->structuredChat([], ['type' => 'object']);
            $this->fail('JSON tidak valid harus ditolak.');
        } catch (RuntimeException $exception) {
            // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
            $this->assertStringContainsString('batas percobaan', $exception->getMessage());
        }
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        Http::assertSentCount(2);
        Http::swap(new Factory);
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::preventStrayRequests();
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake([OllamaService::MODELS_ENDPOINT => Http::failedConnection()]);
        $status = app(OllamaService::class)->checkConnection();
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertFalse($status['connected']);
        $this->assertStringContainsString('waktu tunggu', $status['message']);
        $this->assertStringContainsString('Jalankan Ollama', $status['message']);
        $this->assertStringNotContainsString('Periksa koneksi internet', $status['message']);
    }

    // Skenario: Argumen alat rusak ditolak sebelum eksekusi.
    public function test_malformed_tool_arguments_are_rejected_before_execution(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake([OllamaService::ENDPOINT => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [
            ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'search_project_documents', 'arguments' => '[]']],
        ]]]]])]);
        $this->expectExceptionMessage('harus berupa objek JSON');
        app(OllamaService::class)->chat([]);
    }

    public function test_health_checks_gateway_models_without_exposing_the_token(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake([
            OllamaService::MODELS_ENDPOINT => Http::response(['data' => [['id' => config('ai.embed_model')], ['id' => config('ai.chat_model')]]]),
            OllamaService::ENDPOINT => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => 'siap']]]]),
        ]);
        $health = app(OllamaService::class)->checkConnection();

        $this->assertTrue($health['connected']);
        $this->assertTrue($health['chat_available']);
        $this->assertTrue($health['embedding_available']);
        $this->assertContains('qwen3.5:2b', $health['models']);
        $this->assertContains(config('ai.embed_model'), $health['models']);
        $this->assertStringContainsString('Ollama lokal terhubung', $health['message']);
        $this->assertStringNotContainsString('test-secret', json_encode($health, JSON_THROW_ON_ERROR));
        Http::assertSentCount(2);
    }
}
