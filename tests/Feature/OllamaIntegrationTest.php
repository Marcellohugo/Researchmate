<?php

namespace Tests\Feature;

use App\Services\AI\OllamaService;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('ollama')]
/** Memeriksa OllamaIntegrationTest melalui kondisi awal, aksi yang dijalankan, serta assertion hasil dan efek samping. */
class OllamaIntegrationTest extends TestCase
{
    protected const USES_LIVE_OLLAMA = true;

    // Skenario: Integrasi opsional menguji model lokal nyata, vektor embedding, dan jawaban sesuai skema JSON.
    public function test_real_local_models_generate_embedding_and_schema_valid_json(): void
    {
        if (getenv('RUN_OLLAMA_TESTS') !== '1') {
            $this->markTestSkipped('Aktifkan RUN_OLLAMA_TESTS=1 untuk menguji Ollama lokal yang sebenarnya.');
        }
        $ai = app(OllamaService::class);
        $status = $ai->checkConnection();
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertTrue($status['connected'], $status['message']);
        $this->assertTrue($status['chat_available'], 'Model chat lokal belum tersedia.');
        $this->assertTrue($status['embedding_available'], 'Model embedding lokal belum tersedia.');
        $messages = [['role' => 'user', 'content' => 'Wajib panggil get_project dengan project_id 4 untuk membaca nama proyek, lalu sebutkan namanya.']];
        $tool = ['type' => 'function', 'function' => ['name' => 'get_project', 'description' => 'Membaca nama proyek riset.',
            'parameters' => ['type' => 'object', 'properties' => ['project_id' => ['type' => 'integer']], 'required' => ['project_id']]]];
        $call = $ai->chat($messages, ['tools' => [$tool], 'max_tokens' => 256]);
        $this->assertSame('get_project', $call['tool_calls'][0]['function']['name'] ?? null);
        $this->assertSame(4, $call['tool_calls'][0]['function']['arguments']['project_id'] ?? null);
        $messages[] = $call;
        $messages[] = ['role' => 'tool', 'tool_call_id' => $call['tool_calls'][0]['id'], 'content' => '{"title":"Riset Pendidikan"}'];
        $answer = $ai->chat($messages, ['max_tokens' => 128]);
        $this->assertStringContainsString('Riset Pendidikan', $answer['content']);
        $embedding = $ai->generateEmbedding('Penelitian menggunakan bukti dokumen.');
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertNotEmpty($embedding);
        $this->assertIsFloat($embedding[0]);
        $result = $ai->structuredChat([['role' => 'user', 'content' => 'Kembalikan objek JSON dengan status siap dan angka 7.']], [
            'type' => 'object', 'required' => ['status', 'number'], 'additionalProperties' => false,
            'properties' => ['status' => ['type' => 'string', 'enum' => ['siap']], 'number' => ['type' => 'integer', 'enum' => [7]]],
        ]);
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame('siap', $result['status']);
        $this->assertSame(7, $result['number']);
    }
}
