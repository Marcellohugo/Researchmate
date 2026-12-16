<?php

declare(strict_types=1);

namespace App\Services\AI;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use JsonException;
use RuntimeException;

/** Chat dan agen memakai penyedia terpilih. Embedding selalu melalui Ollama lokal. */
class OllamaService
{
    /** Menyediakan validator skema untuk memeriksa keluaran AI sebelum dipakai aplikasi. */
    public function __construct(private JsonSchemaValidator $validator) {}

    private const SENOPATI_CHAT = 'https://senopati.lab-alpro.com/llm-gateway/v1/chat/completions';

    public const ENDPOINT = 'http://127.0.0.1:11434/v1/chat/completions';

    public const EMBEDDINGS_ENDPOINT = 'http://127.0.0.1:11434/v1/embeddings';

    public const MODELS_ENDPOINT = 'http://127.0.0.1:11434/v1/models';

    /**
     * Menyiapkan pesan function calling dan memvalidasi pesan asisten serta argumen alat dari gateway.
     *
     * @param  list<array<string, mixed>>  $messages
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function chat(array $messages, array $options = []): array
    {
        if (! in_array(config('ai.chat_provider'), ['ollama', 'senopati'], true)) {
            throw new RuntimeException('AI_CHAT_PROVIDER harus bernilai senopati atau ollama.');
        }
        // OpenAI compatibility menerima arguments sebagai string JSON, bukan objek PHP.
        foreach ($messages as &$message) {
            unset($message['tool_name']);
            if (isset($message['tool_calls'])) {
                foreach ($message['tool_calls'] as &$call) {
                    if (is_array($call['function']['arguments'] ?? null)) {
                        $call['function']['arguments'] = json_encode((object) $call['function']['arguments'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                    }
                }
                unset($call);
            }
        }
        unset($message);
        // Bentuk payload chat dari model, pesan, temperatur, dan batas token yang dikonfigurasi.
        $payload = [
            'model' => $options['model'] ?? config('ai.chat_model'),
            'messages' => $messages,
            'stream' => false,
            'reasoning_effort' => 'none',
            'temperature' => config('ai.temperature', 0.2),
            'max_tokens' => $options['max_tokens'] ?? (int) config('ai.max_output_tokens', 4096),
        ];
        if (isset($options['format'])) {
            $payload['response_format'] = ['type' => 'json_schema', 'json_schema' => ['name' => 'researchmate_result', 'schema' => $options['format'], 'strict' => true]];
        }
        if (isset($options['tools'])) {
            $payload['tools'] = $options['tools'];
        }
        $data = config('ai.chat_provider') === 'senopati'
            ? $this->senopatiChat($payload)
            : $this->send(self::ENDPOINT, $payload);
        if (($data['choices'][0]['finish_reason'] ?? null) === 'length') {
            throw new RuntimeException('Jawaban Qwen terpotong karena batas token. Kurangi cakupan permintaan atau naikkan AI_MAX_OUTPUT_TOKENS.');
        }
        $message = $data['choices'][0]['message'] ?? null;
        if (! is_array($message) || ($message['role'] ?? '') !== 'assistant') {
            throw new RuntimeException('Model chat mengembalikan pesan yang tidak valid.');
        }
        // Periksa bentuk respons assistant dan tool_calls sebelum bagian mana pun dapat dieksekusi aplikasi.
        $calls = $message['tool_calls'] ?? [];
        if (! is_array($calls) || ! array_is_list($calls)) {
            throw new RuntimeException('Model chat mengembalikan daftar alat yang tidak valid.');
        }
        $result = ['role' => 'assistant', 'content' => $message['content'] ?? ''];
        if (! is_string($result['content']) || ($calls === [] && trim($result['content']) === '')) {
            throw new RuntimeException('Model chat mengembalikan jawaban kosong atau tidak valid. Coba lagi setelah beberapa saat.');
        }
        foreach ($calls as $call) {
            if (! is_array($call) || ! is_string($call['id'] ?? null) || $call['id'] === ''
                || ($call['type'] ?? '') !== 'function' || ! is_string($call['function']['name'] ?? null)
                || ! is_string($call['function']['arguments'] ?? null)) {
                throw new RuntimeException('Permintaan alat dari model tidak valid.');
            }
            try {
                $arguments = json_decode($call['function']['arguments'], false, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new RuntimeException('Argumen alat model bukan JSON yang valid.');
            }
            if (! $arguments instanceof \stdClass) {
                throw new RuntimeException('Argumen alat model harus berupa objek JSON.');
            }
            $call['function']['arguments'] = json_decode($call['function']['arguments'], true, 512, JSON_THROW_ON_ERROR);
            $result['tool_calls'][] = $call;
        }

        return $result;
    }

    /**
     * Meminta JSON sesuai skema dan mengirim umpan balik perbaikan sampai batas percobaan tercapai.
     *
     * @param  list<array<string, mixed>>  $messages
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public function structuredChat(array $messages, array $schema): array
    {
        // Nyatakan skema pada instruksi dan response_format agar model memiliki kontrak keluaran yang sama dengan validator.
        $schemaPrompt = 'Kembalikan hanya JSON sesuai skema berikut: '.json_encode($schema, JSON_THROW_ON_ERROR);
        if (($messages[0]['role'] ?? null) === 'system') {
            $messages[0]['content'] .= "\n".$schemaPrompt;
        } else {
            array_unshift($messages, ['role' => 'system', 'content' => $schemaPrompt]);
        }
        $lastError = 'JSON tidak valid';
        // Perbaikan JSON memiliki batas konfigurasi yang dijepit maksimal lima retry; error HTTP ditangani terpisah.
        for ($attempt = 0; $attempt <= max(0, min(5, (int) config('ai.max_retries', 2))); $attempt++) {
            $message = $this->chat($messages, ['format' => $schema]);
            try {
                $value = json_decode($message['content'], false, 512, JSON_THROW_ON_ERROR);
                // Validasi objek JSON sebelum mengubahnya menjadi array PHP agar objek kosong dan daftar kosong tetap dibedakan.
                $this->validator->validate($value, $schema);
                $decoded = json_decode($message['content'], true, 512, JSON_THROW_ON_ERROR);
                if (! is_array($decoded)) {
                    throw new RuntimeException('Hasil terstruktur harus berupa objek JSON.');
                }

                return $decoded;
            } catch (JsonException|RuntimeException $exception) {
                $lastError = $exception->getMessage();
                $messages[] = ['role' => 'assistant', 'content' => $message['content']];
                $messages[] = ['role' => 'user', 'content' => 'JSON sebelumnya gagal validasi: '.$lastError.'. Perbaiki sesuai skema; jangan menambah fakta atau sumber.'];
            }
        }
        throw new RuntimeException('AI gagal menghasilkan JSON valid setelah batas percobaan: '.$lastError);
    }

    /**
     * Membuat satu embedding melalui jalur batch agar validasi respons tetap sama.
     *
     * @return list<float>
     */
    public function generateEmbedding(string $text): array
    {
        return $this->generateEmbeddings([$text])[0];
    }

    /**
     * Meminta embedding batch dan menjaga jumlah, indeks, nilai angka, serta konsistensi dimensinya.
     *
     * @param  list<string>  $texts
     * @return list<list<float>>
     */
    public function generateEmbeddings(array $texts, ?int $timeout = null): array
    {
        if ($texts === []) {
            return [];
        }
        $data = $this->send(self::EMBEDDINGS_ENDPOINT, ['model' => config('ai.embed_model'), 'input' => $texts], $timeout);
        $items = $data['data'] ?? null;
        if (! is_array($items) || count($items) !== count($texts)) {
            throw new RuntimeException('Jumlah embedding Ollama tidak sesuai jumlah teks.');
        }
        $result = [];
        $dimensions = null;
        // Cocokkan setiap indeks embedding dengan input, tolak duplikasi, lalu validasi panjang dan nilai vektor.
        foreach ($items as $item) {
            $index = $item['index'] ?? null;
            $vector = $item['embedding'] ?? null;
            if (! is_int($index) || $index < 0 || $index >= count($texts) || isset($result[$index])
                || ! is_array($vector) || ! array_is_list($vector) || $vector === []) {
                throw new RuntimeException('Indeks atau vektor embedding tidak valid.');
            }
            $normalized = [];
            foreach ($vector as $number) {
                if ((! is_int($number) && ! is_float($number)) || ! is_finite((float) $number)) {
                    throw new RuntimeException('Embedding mengandung angka tidak valid.');
                }
                $normalized[] = (float) $number;
            }
            // Vektor nol atau nilai tak berhingga tidak memiliki kemiripan cosine yang sah.
            $norm = array_sum(array_map(fn (float $n): float => $n * $n, $normalized));
            if ($norm === 0.0 || ! is_finite($norm)) {
                throw new RuntimeException('Norma vektor embedding tidak valid atau bernilai nol.');
            }
            $dimensions ??= count($normalized);
            if (count($normalized) !== $dimensions) {
                throw new RuntimeException('Dimensi embedding tidak konsisten dalam satu respons.');
            }
            $result[$index] = $normalized;
        }
        // Pulihkan urutan input meskipun gateway mengembalikan embedding dengan indeks yang tidak berurutan.
        ksort($result);

        return array_values($result);
    }

    /**
     * Mengambil daftar model dan memeriksa bahwa tiap entri memiliki identitas string.
     *
     * @return list<array<string, mixed>>
     */
    public function listModels(): array
    {
        $data = $this->send(self::MODELS_ENDPOINT);
        $models = $data['data'] ?? null;
        if (! is_array($models) || ! array_is_list($models)) {
            throw new RuntimeException('Daftar model Ollama tidak valid.');
        }
        foreach ($models as $model) {
            if (! is_array($model) || ! is_string($model['id'] ?? null)) {
                throw new RuntimeException('Identitas model Ollama tidak valid.');
            }
        }

        return $models;
    }

    /**
     * Memeriksa penyedia chat aktif dan model embedding bila indeks vektor digunakan.
     *
     * @return array<string, mixed>
     */
    public function checkConnection(): array
    {
        try {
            if (config('ai.chat_provider') === 'senopati') {
                $this->chat([['role' => 'user', 'content' => 'Jawab hanya: siap']], ['max_tokens' => 64]);
                $textOnly = (bool) config('ai.text_index_only');
                $names = $textOnly ? [] : array_column($this->listModels(), 'id');
                $embed = in_array(config('ai.embed_model'), $names, true);

                return ['connected' => true, 'chat_available' => true, 'embedding_available' => $embed,
                    'models' => array_values(array_unique([config('ai.chat_model'), ...$names])),
                    'message' => 'Senopati qwen3:14b terhubung. '.($textOnly ? 'Indeks teks lokal aktif.' : ($embed ? 'Embedding lokal tersedia.' : 'Model embedding lokal belum tersedia.'))];
            }
            // Model harus benar-benar terpasang; nama konfigurasi saja tidak membuktikan kesiapan inferensi.
            $names = array_column($this->listModels(), 'id');
            $chat = in_array(config('ai.chat_model'), $names, true);
            $embed = in_array(config('ai.embed_model'), $names, true);
            if ($chat) {
                $this->chat([['role' => 'user', 'content' => 'Jawab hanya: siap']], ['max_tokens' => 16]);
            }

            return ['connected' => true, 'chat_available' => $chat, 'embedding_available' => $embed,
                'models' => $names, 'message' => $chat && $embed ? 'Ollama lokal terhubung; model chat dan embedding tersedia.' : 'Ollama lokal terhubung; model yang dikonfigurasi belum lengkap.'];
        } catch (RuntimeException $exception) {
            return ['connected' => false, 'chat_available' => false, 'embedding_available' => false, 'models' => [], 'message' => $exception->getMessage()];
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function senopatiChat(array $payload): array
    {
        $key = trim((string) config('ai.senopati_key'));
        $desktop = config('nativephp-internal.running') && PHP_OS_FAMILY === 'Windows';
        if ($desktop && $key === '') {
            $directory = getenv('LOCALAPPDATA');
            if ($directory) {
                $path = $directory.'/ResearchMate/senopati.key';
                $key = is_readable($path) ? trim((string) file_get_contents($path)) : '';
            }
        }
        if ($key === '' || preg_match('/\s/', $key)) {
            throw new RuntimeException($desktop
                ? 'Simpan kunci Senopati tanpa awalan Bearer di %LOCALAPPDATA%\ResearchMate\senopati.key, lalu coba lagi.'
                : 'Isi SENOPATI_API_KEY dengan kunci Senopati tanpa awalan Bearer.');
        }

        // Hanya endpoint chat tetap ini yang boleh menerima token, termasuk saat terjadi redirect.
        $payload['model'] = config('ai.chat_model');
        try {
            $response = Http::acceptJson()->withoutRedirecting()->withToken($key)
                ->connectTimeout(12)->timeout(max(1, min(1800, (int) config('ai.ollama_timeout', 600))))
                ->post(self::SENOPATI_CHAT, $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('Senopati belum merespons. Periksa koneksi internet lalu coba lagi.');
        }
        if (! $response->successful()) {
            $hint = match ($response->status()) {
                401, 403 => 'Periksa kunci dan izin akses kelompok.',
                429 => 'Batas permintaan tercapai. Tunggu sebentar lalu coba lagi.',
                408, 502, 503, 504 => 'Layanan sedang sibuk. Coba lagi nanti.',
                default => 'Periksa ketersediaan model dan layanan.',
            };
            throw new RuntimeException('Permintaan Senopati gagal (HTTP '.$response->status().'). '.$hint);
        }

        $data = $response->json();
        if (! is_array($data)) {
            throw new RuntimeException('Respons Senopati tidak dapat dibaca.');
        }

        return $data;
    }

    /**
     * Mengirim permintaan hanya ke Ollama lokal tanpa token, redirect, atau fallback eksternal.
     *
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    private function send(string $endpoint, ?array $payload = null, ?int $timeout = null): array
    {
        $url = $this->baseUrl().substr($endpoint, strlen('http://127.0.0.1:11434'));
        try {
            $request = Http::acceptJson()->connectTimeout(10)
                ->timeout(max(1, min(1800, $timeout ?? (int) config('ai.ollama_timeout', 600))))
                ->withOptions(['allow_redirects' => false]);
            $response = $payload === null ? $request->get($url) : $request->post($url, $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('Ollama lokal tidak dapat dihubungi atau waktu tunggu habis. Jalankan Ollama dan periksa OLLAMA_URL; model mungkin masih dimuat.');
        }
        if (! $response->successful()) {
            // Sebagian grammar skema ditolak Ollama; mode objek tetap wajib lolos validator skema lokal.
            $error = $response->json('error');
            if ($endpoint === self::ENDPOINT && $response->status() === 400
                && ($payload['response_format']['type'] ?? null) === 'json_schema'
                && is_array($error) && ($error['type'] ?? null) === 'invalid_request_error'
                && is_string($error['message'] ?? null)
                && str_contains($error['message'], 'Failed to initialize samplers: failed to parse grammar')) {
                $payload['response_format'] = ['type' => 'json_object'];

                return $this->send($endpoint, $payload, $timeout);
            }
            // Pesan kegagalan hanya memuat status dan petunjuk aman, bukan badan respons privat atau kredensial.
            $hint = match ($response->status()) {
                401, 403 => 'Periksa izin akses ke layanan Ollama lokal.',
                404 => 'Model belum tersedia; pasang model chat dan embedding dengan ollama pull.',
                408, 504 => 'Waktu tunggu Ollama habis; model lokal mungkin masih dimuat.',
                429, 503 => 'Ollama sedang sibuk; tunggu permintaan sebelumnya selesai.',
                502 => 'Layanan Ollama tidak tersedia; periksa proses lokalnya.',
                default => 'Periksa model terpasang dan layanan Ollama lokal.',
            };
            throw new RuntimeException('Permintaan Ollama lokal gagal (HTTP '.$response->status().'). '.$hint);
        }
        $data = $response->json();
        if (! is_array($data)) {
            throw new RuntimeException('Respons Ollama bukan JSON yang valid.');
        }

        return $data;
    }

    private function baseUrl(): string
    {
        $url = rtrim((string) config('ai.ollama_url', 'http://127.0.0.1:11434'), '/');
        $parts = parse_url($url);
        if ($parts === false || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || ! in_array(strtolower($parts['host'] ?? ''), ['localhost', '127.0.0.1', '[::1]', 'host.docker.internal', 'ollama'], true)
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new RuntimeException('OLLAMA_URL harus menunjuk ke layanan lokal tanpa path, kredensial, atau parameter URL.');
        }

        return $url;
    }
}
