<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Models\Paper;

final class PaperIdentity
{
    /**
     * Identitas tetap lebih kuat daripada judul. Kesamaan judul saja perlu konfirmasi.
     *
     * @param  iterable<Paper>  $papers
     * @param  array<string, mixed>  $record
     * @return array{paper: Paper, field: 'doi'|'openalex_id'|'title'}|null
     */
    public static function match(iterable $papers, array $record): ?array
    {
        $doi = OpenAlexService::normalizeDoi($record['doi'] ?? null);
        $title = self::title($record['title'] ?? '');
        $candidate = null;
        foreach ($papers as $paper) {
            if ($doi && $paper->doi === $doi) {
                return ['paper' => $paper, 'field' => 'doi'];
            }
            if ($paper->openalex_id && $paper->openalex_id === ($record['openalex_id'] ?? null)) {
                return ['paper' => $paper, 'field' => 'openalex_id'];
            }
            if ($doi && $paper->doi || $paper->publication_year && isset($record['publication_year']) && $paper->publication_year !== $record['publication_year']) {
                continue;
            }
            if ($title !== '' && self::title($paper->title) === $title) {
                $candidate = ['paper' => $paper, 'field' => 'title'];
            }
        }

        return $candidate;
    }

    private static function title(string $title): string
    {
        return trim(preg_replace('/[\p{P}\s]+/u', ' ', mb_strtolower($title)) ?? '');
    }
}
