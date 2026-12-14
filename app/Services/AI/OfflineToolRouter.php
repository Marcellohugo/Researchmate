<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Services\Academic\OpenAlexService;
use InvalidArgumentException;

/** Dalam demo luring, aturan tetap menggantikan keputusan model. Alat DOI tetap dijalankan. */
final class OfflineToolRouter
{
    /** @return array{tool: string, arguments: array{doi: string}, result: array{doi: ?string}} */
    public function run(string $prompt): array
    {
        if (mb_strlen($prompt) > 500) {
            throw new InvalidArgumentException('Gunakan maksimal 500 karakter untuk perintah.');
        }

        $prompt = trim($prompt);
        if (preg_match('~\A(?:(?:normalisasi|rapikan)\h+)?doi(?:\h*:\h*|\h+)(.+)\z~iu', $prompt, $match) === 1) {
            $doi = $match[1];
        } elseif (preg_match('~\A(?:10\.|https?://(?:dx\.)?doi\.org/)~i', $prompt) === 1) {
            $doi = $prompt;
        } else {
            throw new InvalidArgumentException('Masukkan satu DOI atau ketik “Normalisasi DOI 10.1234/ABC”.');
        }

        if (mb_strlen($doi) > 255) {
            throw new InvalidArgumentException('DOI atau tautannya maksimal 255 karakter.');
        }
        if (preg_match('~[\s\p{Cc}]~u', $doi) !== 0 || preg_match('~[,;](?:https?://(?:dx\.)?doi\.org/)?10\.\d{4,9}/~i', $doi)) {
            throw new InvalidArgumentException('Masukkan satu DOI tanpa spasi atau perintah tambahan.');
        }

        return [
            'tool' => 'normalize_doi',
            'arguments' => ['doi' => $doi],
            'result' => ['doi' => OpenAlexService::normalizeDoi($doi)],
        ];
    }
}
