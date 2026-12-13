<?php

namespace Tests\Support;

/** Membentuk respons mock chat dan embedding dengan struktur gateway Ollama lokal. */
class GatewayFixture
{
    // Bungkus teks assistant pada struktur choices/message yang mengikuti kontrak gateway.
    public static function chat(string $content): array
    {
        return ['choices' => [['message' => ['role' => 'assistant', 'content' => $content]]]];
    }

    // Bungkus vektor fixture dengan indeks yang dapat dipakai untuk memulihkan urutan input.
    public static function embeddings(array $vectors): array
    {
        return ['data' => array_map(fn ($vector, $index) => ['index' => $index, 'embedding' => $vector], $vectors, array_keys($vectors))];
    }
}
