<?php

namespace Tests\Feature;

use App\Services\AI\OllamaService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Support\GatewayFixture;
use Tests\TestCase;

class SenopatiGatewayTest extends TestCase
{
    private const CHAT = 'https://senopati.lab-alpro.com/llm-gateway/v1/chat/completions';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ai.chat_provider' => 'senopati',
            'ai.chat_model' => 'qwen3:14b',
            'ai.senopati_key' => 'demo-test',
            'ai.ollama_url' => 'http://127.0.0.1:11434',
        ]);
        Http::preventStrayRequests();
    }

    public function test_only_senopati_chat_receives_the_bearer_token(): void
    {
        Http::fake([
            self::CHAT => Http::response(GatewayFixture::chat('Halo!')),
            OllamaService::EMBEDDINGS_ENDPOINT => Http::response(GatewayFixture::embeddings([[1, 2]])),
        ]);
        $ai = app(OllamaService::class);
        $messages = [['role' => 'user', 'content' => 'halo']];

        $this->assertSame('Halo!', $ai->chat($messages)['content']);
        $this->assertSame([1.0, 2.0], $ai->generateEmbedding('Sumber lokal'));
        Http::assertSent(fn (Request $request) => $request->url() === self::CHAT
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer demo-test')
            && $request['model'] === 'qwen3:14b'
            && $request['messages'] === $messages
            && ! str_contains($request->body(), 'demo-test'));
        Http::assertSent(fn (Request $request) => $request->url() === OllamaService::EMBEDDINGS_ENDPOINT
            && $request['model'] === config('ai.embed_model')
            && ! $request->hasHeader('Authorization'));
        Http::assertSentCount(2);
    }

    public function test_unauthorized_chat_does_not_expose_the_response_or_retry_locally(): void
    {
        Http::fake([self::CHAT => Http::response(['error' => ['message' => 'private-detail demo-test']], 401)]);

        try {
            app(OllamaService::class)->chat([['role' => 'user', 'content' => 'halo']]);
            $this->fail('Kunci yang ditolak harus menghentikan permintaan.');
        } catch (RuntimeException $exception) {
            $this->assertStringNotContainsString('demo-test', $exception->getMessage());
            $this->assertStringNotContainsString('private-detail', $exception->getMessage());
        }
        Http::assertSentCount(1);
    }

    public function test_missing_key_stops_chat_before_any_http_request(): void
    {
        config(['ai.senopati_key' => '']);
        Http::fake();

        try {
            app(OllamaService::class)->chat([['role' => 'user', 'content' => 'halo']]);
            $this->fail('Permintaan tanpa kunci seharusnya ditolak.');
        } catch (RuntimeException $exception) {
            $this->assertNotEmpty($exception->getMessage());
        }
        Http::assertNothingSent();
    }
}
