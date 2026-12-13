<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Models\Paper;
use App\Models\ResearchProject;
use App\Models\ResearchRun;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Menelusuri metadata OpenAlex, menormalkan hasil, dan mengaitkan artikel nyata ke koleksi proyek. */
class OpenAlexService
{
    public function __construct(private readonly ProjectPaperMetadata $metadata) {}

    /**
     * Mencari artikel berdasarkan kata kunci dan rentang tahun dengan batas hasil, cache, serta validasi respons.
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $query, ?int $yearFrom = null, ?int $yearTo = null, int $limit = 20, bool $fullTextOnly = false): array
    {
        $parameters = ['search' => $query, 'per-page' => max(1, min($limit, (int) config('ai.max_papers', 20)))];
        $filters = [];
        if ($fullTextOnly) {
            $filters = ['type:article', 'open_access.is_oa:true', 'has_content.pdf:true'];
        }
        if ($yearFrom !== null) {
            $filters[] = 'from_publication_date:'.$yearFrom.'-01-01';
        }
        if ($yearTo !== null) {
            $filters[] = 'to_publication_date:'.$yearTo.'-12-31';
        }
        if ($filters !== []) {
            $parameters['filter'] = implode(',', $filters);
        }
        $key = (string) config('ai.openalex_key', '');

        // Cache satu jam memakai hash parameter pencarian; token tidak dimasukkan pada URL maupun kunci cache.
        return Cache::remember('openalex:pdf-v1:'.hash('sha256', json_encode($parameters, JSON_THROW_ON_ERROR)), now()->addHour(), function () use ($parameters, $key, $fullTextOnly): array {
            $request = Http::acceptJson()->connectTimeout(5)->timeout(max(1, min(120, (int) config('ai.academic_timeout', 15))))->withoutRedirecting()->retry(2, 500, throw: false);
            if ($key !== '') {
                $request->withToken($key);
            }
            try {
                $response = $request->get('https://api.openalex.org/works', $parameters);
            } catch (ConnectionException $exception) {
                throw new \RuntimeException('OpenAlex tidak dapat dihubungi atau waktu tunggu habis.', 0, $exception);
            }
            if (in_array($response->status(), [401, 403], true)) {
                throw new \RuntimeException('OpenAlex menolak autentikasi. Periksa OPENALEX_API_KEY di konfigurasi lokal.');
            }
            if ($response->status() === 429) {
                throw new \RuntimeException('Batas permintaan OpenAlex tercapai. Tunggu sebelum mencoba lagi.');
            }
            if (! $response->successful()) {
                throw new \RuntimeException('OpenAlex tidak dapat diakses (HTTP '.$response->status().'). Hasil sebelumnya tetap tersimpan.');
            }
            $results = $response->json('results');
            if (! is_array($results)) {
                throw new \RuntimeException('Format respons OpenAlex tidak valid.');
            }
            $papers = [];
            foreach ($results as $record) {
                if (is_array($record) && is_string($record['title'] ?? null) && $record['title'] !== '') {
                    $paper = $this->normalize($record);
                    if (! $fullTextOnly || ($paper['pdf_url'] !== null && $paper['openalex_id'] !== null)) {
                        $papers[] = $paper;
                    }
                }
            }

            return $papers;
        });
    }

    /** @return array<string, mixed> */
    public function work(string $id): array
    {
        if (preg_match('/^W\d+$/', $id) !== 1) {
            throw new \InvalidArgumentException('Identitas OpenAlex tidak valid.');
        }

        return Cache::remember('openalex:pdf-work:'.$id, now()->addHour(), function () use ($id): array {
            $request = Http::acceptJson()->connectTimeout(5)->timeout(20)->withoutRedirecting();
            if (config('ai.openalex_key')) {
                $request->withToken((string) config('ai.openalex_key'));
            }
            $response = $request->get('https://api.openalex.org/works/'.$id);
            $record = $response->json();
            if (! $response->successful() || ! is_array($record) || ($record['id'] ?? '') !== 'https://openalex.org/'.$id || ! is_string($record['title'] ?? null)) {
                throw new \RuntimeException('Artikel OpenAlex belum dapat diambil. Coba kembali beberapa saat lagi.');
            }
            $paper = $this->normalize($record);
            if ($paper['pdf_url'] === null) {
                throw new \RuntimeException('Sumber ini belum menyediakan tautan PDF akses terbuka. Tambahkan PDF lengkap sebelum analisis.');
            }

            return $paper;
        });
    }

    /** Menghapus awalan URL/doi, menyeragamkan huruf, lalu memeriksa bentuk DOI sebelum dipakai. */
    public static function normalizeDoi(?string $doi): ?string
    {
        if ($doi === null) {
            return null;
        }
        $doi = strtolower(trim(preg_replace('~^(?:https?://(?:dx\.)?doi\.org/|doi:\s*)~i', '', trim($doi)) ?? ''));

        return preg_match('~^10\.\d{4,9}/[^\s\x00-\x1f]+$~', $doi) === 1 ? $doi : null;
    }

    /** @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    // Ubah authorships, inverted index abstrak, DOI, tahun, jurnal, dan URL penyedia ke bentuk metadata aplikasi.
    private function normalize(array $record): array
    {
        $authors = [];
        foreach ((array) ($record['authorships'] ?? []) as $author) {
            $name = is_array($author) ? ($author['author']['display_name'] ?? null) : null;
            if (is_string($name)) {
                $authors[] = $name;
            }
        }
        $abstract = null;
        $index = $record['abstract_inverted_index'] ?? null;
        if (is_array($index)) {
            $words = [];
            foreach ($index as $word => $positions) {
                foreach ((array) $positions as $position) {
                    if (is_int($position) && $position >= 0 && $position < 20000) {
                        $words[$position] = $word;
                    }
                }
            }
            // Posisi kata pada inverted index dibatasi lalu diurutkan kembali untuk memulihkan urutan abstrak.
            ksort($words);
            $abstract = implode(' ', $words);
        }
        $source = is_array($record['primary_location'] ?? null) ? $record['primary_location'] : [];
        $doi = self::normalizeDoi(is_string($record['doi'] ?? null) ? $record['doi'] : null);
        $pdfUrl = null;
        $locations = array_merge([$record['best_oa_location'] ?? null, $source], (array) ($record['locations'] ?? []));
        foreach ($locations as $location) {
            if (is_array($location) && ($location['is_oa'] ?? false) === true && ($candidate = $this->sourceUrl($location['pdf_url'] ?? null))) {
                $host = strtolower((string) parse_url($candidate, PHP_URL_HOST));
                if ($host !== 'content.openalex.org') {
                    $pdfUrl = $candidate;
                    break;
                }
            }
        }

        return [
            'doi' => $doi, 'title' => mb_substr((string) $record['title'], 0, 2000), 'abstract' => $abstract,
            'authors' => $authors, 'publication_year' => is_int($record['publication_year'] ?? null) ? $record['publication_year'] : null,
            'journal_name' => is_string($source['source']['display_name'] ?? null) ? mb_substr($source['source']['display_name'], 0, 255) : null,
            'source_url' => $this->sourceUrl($source['landing_page_url'] ?? null) ?? ($doi ? 'https://doi.org/'.$doi : null),
            'pdf_url' => $pdfUrl,
            'openalex_id' => is_string($record['id'] ?? null) && preg_match('~^https://openalex\.org/W\d+$~', $record['id']) === 1 ? $record['id'] : null,
            'metadata_source' => 'openalex', 'metadata_verification_status' => 'metadata_unverified',
        ];
    }

    /** Menyaring tautan sumber agar hanya HTTP/HTTPS berhost tanpa kredensial dan dengan panjang terbatas. */
    private function sourceUrl(mixed $url): ?string
    {
        if (! is_string($url) || strlen($url) > 4000) {
            return null;
        }
        $parts = parse_url($url);

        if ($parts === false || empty($parts['host']) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return null;
        }
        $host = strtolower($parts['host']);
        if (! str_contains($host, '.') || preg_match('/(?:^|\.)(?:localhost|local|internal)$/D', $host) || preg_match('/^[0-9.]+$/D', $host) || str_contains($host, ':')) {
            return null;
        }

        return $url;
    }

    /** @param list<array<string, mixed>> $records
     * @return list<int>
     */
    // Deduplicasi artikel global dan kaitkan ke proyek di bawah lock tanpa melampaui batas koleksi.
    public function save(ResearchProject $project, array $records, ?ResearchRun $run = null, bool $allowSameTitle = false): array
    {
        return DB::transaction(function () use ($project, $records, $run, $allowSameTitle): array {
            $locked = ResearchProject::query()->lockForUpdate()->findOrFail($project->id);
            if ($run === null && $locked->runs()->blocking()->exists()) {
                throw new \RuntimeException('Koleksi literatur tidak dapat diubah saat alur riset masih berjalan.');
            }
            if ($run !== null) {
                $lockedRun = ResearchRun::query()->where('project_id', $locked->id)->whereKey($run->id)->lockForUpdate()->firstOrFail();
                if ($lockedRun->status === 'cancelled') {
                    throw new \RuntimeException('Alur dibatalkan; hasil penelusuran tidak disimpan.');
                }
            }
            $limit = (int) config('ai.max_papers', 20);
            // Hitung kapasitas dari relasi yang sudah terpasang; artikel yang sudah ada masih boleh dikembalikan saat koleksi penuh.
            $attached = $this->metadata->forProject($locked);
            $ids = [];
            foreach ($records as $rank => $record) {
                $match = PaperIdentity::match($attached, $record);
                if ($match && ($match['field'] !== 'title' || ! $allowSameTitle)) {
                    $ids[] = $match['paper']->id;

                    continue;
                }
                $paper = null;
                $record['doi'] = self::normalizeDoi($record['doi'] ?? null);
                if (! empty($record['doi'])) {
                    $paper = Paper::query()->where('doi', $record['doi'])->first();
                }
                if ($paper === null && ! empty($record['openalex_id'])) {
                    $paper = Paper::query()->where('openalex_id', $record['openalex_id'])->first();
                }
                if ($paper && $attached->has($paper->id)) {
                    $ids[] = $paper->id;

                    continue;
                }
                if ($attached->count() >= $limit) {
                    continue;
                }
                // Gunakan ulang metadata global yang ditemukan lewat DOI/OpenAlex ID; hanya artikel baru dibuat jika kapasitas mengizinkan.
                $paper ??= Paper::query()->create($record);
                if (! empty($record['pdf_url']) && $paper->pdf_url !== $record['pdf_url']) {
                    $paper->update(['pdf_url' => $record['pdf_url']]);
                }
                $locked->papers()->syncWithoutDetaching([$paper->id => ['relevance_score' => max(0, 1 - $rank / max(1, count($records)))]]);
                $ids[] = $paper->id;
                $attached->put($paper->id, $paper);
            }

            return array_values(array_unique($ids));
        });
    }
}
