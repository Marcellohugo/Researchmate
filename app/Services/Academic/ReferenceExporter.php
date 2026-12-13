<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Models\Paper;

final class ReferenceExporter
{
    public function __construct(private readonly CitationFormatter $formatter) {}

    public function bibtex(Paper $paper): string
    {
        $type = $paper->journal_name ? 'article' : 'misc';
        $pages = $this->pages($paper);
        $fields = [
            'title' => $paper->title, 'author' => implode(' and ', $this->authors($paper)),
            'year' => $paper->publication_year, 'journal' => $paper->journal_name,
            'volume' => $paper->getAttribute('volume'), 'number' => $paper->getAttribute('issue'),
            'pages' => implode('--', $pages), 'doi' => OpenAlexService::normalizeDoi($paper->doi),
            'url' => $this->formatter->safeUrl($paper->source_url),
        ];
        $entries = [];
        foreach ($fields as $key => $value) {
            $value = $this->line($value);
            if ($value === '') {
                continue;
            }
            $escaped = in_array($key, ['url', 'doi'], true)
                ? strtr($value, ['\\' => '%5C', '{' => '%7B', '}' => '%7D'])
                : strtr($value, [
                    '\\' => '\textbackslash{}', '{' => '\textbraceleft{}', '}' => '\textbraceright{}',
                    '$' => '\$', '%' => '\%', '&' => '\&', '#' => '\#', '_' => '\_',
                    '^' => '\textasciicircum{}', '~' => '\textasciitilde{}',
                ]);
            $entries[] = '  '.$key.' = {'.$escaped.'}';
        }

        return '@'.$type.'{researchmate'.$paper->id.",\n".implode(",\n", $entries)."\n}";
    }

    public function ris(Paper $paper): string
    {
        $pages = $this->pages($paper);
        $fields = [
            'TY' => $paper->journal_name ? 'JOUR' : 'GEN', 'TI' => $paper->title,
            'AU' => $this->authors($paper), 'PY' => $paper->publication_year, 'JO' => $paper->journal_name,
            'VL' => $paper->getAttribute('volume'), 'IS' => $paper->getAttribute('issue'),
            'SP' => $pages[0] ?? null, 'EP' => $pages[1] ?? null,
            'DO' => OpenAlexService::normalizeDoi($paper->doi), 'UR' => $this->formatter->safeUrl($paper->source_url),
        ];
        $lines = [];
        foreach ($fields as $tag => $values) {
            foreach ((array) $values as $value) {
                $text = $this->line($value);
                if ($text !== '') {
                    $lines[] = $tag.'  - '.$text;
                }
            }
        }

        return implode("\r\n", $lines)."\r\nER  -";
    }

    /** @return list<string> */
    private function authors(Paper $paper): array
    {
        return array_map(
            fn (array $parts): string => $parts[1] === '' ? $parts[0] : $parts[0].', '.$parts[1],
            $this->formatter->authorNames($paper),
        );
    }

    private function line(mixed $value): string
    {
        return is_scalar($value) ? trim(preg_replace('/[\s\p{Cc}]+/u', ' ', (string) $value) ?? '') : '';
    }

    /** @return list<string> */
    private function pages(Paper $paper): array
    {
        $pages = $this->line($paper->getAttribute('pages'));
        if (preg_match('/^([A-Za-z]*\d+)\s*[-–—]+\s*([A-Za-z]*\d+)$/u', $pages, $range)) {
            return [$range[1], $range[2]];
        }

        return [$pages];
    }
}
