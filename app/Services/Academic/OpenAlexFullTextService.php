<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Jobs\FetchOpenAlexPdf;
use App\Jobs\ProcessDocument;
use App\Models\Document;
use App\Models\Paper;
use App\Models\ResearchProject;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

class OpenAlexFullTextService
{
    /** @param list<array<string, mixed>> $records
     * @return list<array<string, mixed>>
     */
    public function availableRecords(array $records): array
    {
        $deadline = microtime(true) + max(1, min(15, (int) config('ai.academic_timeout', 15)));
        $available = [];
        foreach ($records as $record) {
            if (microtime(true) >= $deadline) {
                break;
            }
            if (is_string($record['pdf_url'] ?? null) && $this->isAvailable($record['pdf_url'])) {
                $available[] = $record;
            }
        }

        return $available;
    }

    public function isAvailable(string $url): bool
    {
        return Cache::remember('openalex-pdf-available:'.hash('sha256', $url), now()->addMinutes(30), function () use ($url): bool {
            $deadline = microtime(true) + 4;
            try {
                for ($redirect = 0; $redirect <= 2; $redirect++) {
                    [$host, $port, $ip] = $this->destination($url);
                    $remaining = $deadline - microtime(true);
                    if ($remaining <= 0) {
                        return false;
                    }
                    $response = Http::withHeaders(['Accept' => 'application/pdf', 'User-Agent' => 'ResearchMate/1.0'])
                        ->connectTimeout(min(2, $remaining))->timeout($remaining)->withoutRedirecting()
                        ->withOptions([
                            'proxy' => '',
                            'curl' => [CURLOPT_RESOLVE => [$host.':'.$port.':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip)]],
                        ])->head($url);
                    if ($response->redirect()) {
                        $location = $response->header('Location');
                        if ($redirect === 2 || $location === '') {
                            return false;
                        }
                        $url = (string) UriResolver::resolve(new Uri($url), new Uri($location));

                        continue;
                    }

                    return $response->successful()
                        && in_array(strtolower(trim(explode(';', $response->header('Content-Type'))[0])), ['application/pdf', 'application/x-pdf'], true)
                        && (int) $response->header('Content-Length') <= $this->maximumBytes();
                }
            } catch (Throwable) {
                return false;
            }

            return false;
        });
    }

    public function enqueue(ResearchProject $project, Paper $paper): Document
    {
        return DB::transaction(function () use ($project, $paper): Document {
            $project = ResearchProject::query()->lockForUpdate()->findOrFail($project->id);
            if (! $project->papers()->whereKey($paper->id)->exists()) {
                throw new RuntimeException('Artikel tidak berada dalam proyek ini.');
            }
            if ($project->runs()->blocking()->exists()) {
                throw new RuntimeException('Tunggu permintaan AI selesai sebelum menambahkan PDF.');
            }
            $existing = $project->documents()->where('paper_id', $paper->id)->latest('id')->first();
            if ($existing !== null && ($existing->extraction_status !== 'failed' || Storage::disk('local')->exists($existing->storage_path))) {
                return $existing;
            }
            $paper->refresh();
            $url = $paper->pdf_url;
            $this->destination((string) $url, false);
            $document = $existing ?? $project->documents()->create([
                'paper_id' => $paper->id,
                'original_filename' => 'artikel-'.$paper->id.'.pdf',
                'storage_path' => 'projects/'.$project->id.'/documents/'.Str::uuid().'.pdf',
                'mime_type' => 'application/pdf', 'file_size' => 0,
                'file_hash' => hash('sha256', 'openalex:'.$project->id.':'.$paper->id.':'.$url),
                'extraction_status' => 'downloading',
            ]);
            if ($existing !== null) {
                $document->update(['extraction_status' => 'downloading', 'error_message' => null]);
            }
            FetchOpenAlexPdf::dispatch($document->id)->afterCommit();

            return $document;
        });
    }

    public function fetch(Document $document): void
    {
        $document->refresh();
        if ($document->extraction_status !== 'downloading') {
            return;
        }
        $temporary = tempnam(sys_get_temp_dir(), 'researchmate-pdf-');
        if ($temporary === false) {
            throw new RuntimeException('Penyimpanan sementara PDF tidak tersedia.');
        }
        $stored = false;
        try {
            $paper = $document->paper;
            if ($paper === null || ! $document->project->papers()->whereKey($paper->id)->exists()) {
                throw new RuntimeException('Artikel sumber tidak lagi tersedia pada proyek.');
            }
            $this->download((string) $paper->pdf_url, $temporary);
            clearstatcache(true, $temporary);
            $size = filesize($temporary);
            if ($size === false || $size < 5 || $size > $this->maximumBytes()
                || file_get_contents($temporary, false, null, 0, 5) !== '%PDF-'
                || ! in_array((new \finfo(FILEINFO_MIME_TYPE))->file($temporary), ['application/pdf', 'application/x-pdf'], true)) {
                throw new RuntimeException('Sumber tidak mengembalikan PDF yang valid atau ukurannya melampaui batas.');
            }
            $hash = hash_file('sha256', $temporary);
            DB::transaction(function () use ($document, $temporary, $size, $hash, &$stored): void {
                $project = ResearchProject::query()->lockForUpdate()->findOrFail($document->project_id);
                $locked = $project->documents()->lockForUpdate()->find($document->id);
                if ($locked === null || $locked->extraction_status !== 'downloading') {
                    throw new RuntimeException('Unduhan dibatalkan karena sumber proyek berubah.');
                }
                if ($project->runs()->blocking()->exists()) {
                    throw new RuntimeException('Tunggu permintaan AI selesai sebelum menambahkan PDF.');
                }
                if ($project->documents()->where('file_hash', $hash)->whereKeyNot($locked->id)->exists()) {
                    throw new RuntimeException('PDF yang sama sudah tersimpan pada proyek ini.');
                }
                $stream = fopen($temporary, 'rb');
                if ($stream === false) {
                    throw new RuntimeException('PDF sementara tidak dapat dibaca.');
                }
                try {
                    $stored = Storage::disk('local')->put($locked->storage_path, $stream);
                } finally {
                    fclose($stream);
                }
                if (! $stored) {
                    throw new RuntimeException('PDF tidak dapat disimpan pada penyimpanan privat.');
                }
                $locked->update(['file_size' => $size, 'file_hash' => $hash, 'extraction_status' => 'queued', 'error_message' => null]);
                DB::afterCommit(function () use (&$stored): void {
                    $stored = false;
                });
                ProcessDocument::dispatch($locked->id)->afterCommit();
            });
        } catch (Throwable $exception) {
            if ($stored) {
                Storage::disk('local')->delete($document->storage_path);
            }
            Document::query()->whereKey($document->id)->where('extraction_status', 'downloading')->update([
                'extraction_status' => 'failed',
                'error_message' => 'PDF belum dapat diunduh atau dibaca. Coba lagi atau unggah PDF yang dapat Anda akses.',
            ]);
            throw $exception;
        } finally {
            @unlink($temporary);
        }
    }

    private function maximumBytes(): int
    {
        return max(1, (int) config('ai.max_pdf_mb', 20)) * 1024 * 1024;
    }

    private function download(string $url, string $temporary): void
    {
        for ($redirect = 0; $redirect <= 3; $redirect++) {
            [$host, $port, $ip] = $this->destination($url);
            if (file_put_contents($temporary, '') === false) {
                throw new RuntimeException('Penyimpanan sementara PDF tidak dapat ditulis.');
            }
            $response = Http::withHeaders(['Accept' => 'application/pdf', 'Accept-Encoding' => 'identity', 'User-Agent' => 'ResearchMate/1.0'])
                ->connectTimeout(5)->timeout(35)->withoutRedirecting()
                ->withOptions([
                    'proxy' => '', 'sink' => $temporary, 'decode_content' => false,
                    'curl' => [CURLOPT_RESOLVE => [$host.':'.$port.':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip)]],
                    'on_headers' => function (ResponseInterface $response): void {
                        if ((int) $response->getHeaderLine('Content-Length') > $this->maximumBytes()) {
                            throw new RuntimeException('PDF melampaui batas ukuran.');
                        }
                    },
                    'progress' => function (int|float $downloadTotal, int|float $downloaded): void {
                        if ($downloaded > $this->maximumBytes()) {
                            throw new RuntimeException('PDF melampaui batas ukuran.');
                        }
                    },
                ])->get($url);
            if ($response->redirect()) {
                $location = $response->header('Location');
                if ($redirect === 3 || $location === '') {
                    throw new RuntimeException('Pengalihan sumber PDF tidak dapat diikuti.');
                }
                $url = (string) UriResolver::resolve(new Uri($url), new Uri($location));

                continue;
            }
            if (! $response->successful()) {
                throw new RuntimeException('Sumber PDF belum tersedia (HTTP '.$response->status().').');
            }
            // Baca stream dengan batas yang sama bila handler HTTP belum menulis berkas tujuan.
            clearstatcache(true, $temporary);
            if (filesize($temporary) === 0) {
                $source = $response->toPsrResponse()->getBody();
                $target = fopen($temporary, 'wb');
                if ($target === false) {
                    throw new RuntimeException('Penyimpanan sementara PDF tidak dapat ditulis.');
                }
                try {
                    $bytes = 0;
                    while (! $source->eof()) {
                        $chunk = $source->read(8192);
                        $bytes += strlen($chunk);
                        if ($bytes > $this->maximumBytes()) {
                            throw new RuntimeException('PDF melampaui batas ukuran.');
                        }
                        fwrite($target, $chunk);
                    }
                } finally {
                    fclose($target);
                }
            }

            return;
        }
    }

    /** @return array{string, int, string} */
    private function destination(string $url, bool $resolve = true): array
    {
        $parts = strlen($url) <= 4000 && ! preg_match('/[\x00-\x20\x7f]/', $url) ? parse_url($url) : false;
        $host = is_array($parts) ? strtolower($parts['host'] ?? '') : '';
        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || $host === 'content.openalex.org'
            || ! str_contains($host, '.') || preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/D', $host) !== 1
            || preg_match('/(?:^|\.)(?:localhost|local|internal)$/D', $host) === 1) {
            throw new RuntimeException('Tautan PDF harus menggunakan alamat web publik yang aman.');
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($resolve ? $this->resolveHost($host) : []);
        if (! $resolve && $ips === []) {
            return [$host, $parts['scheme'] === 'https' ? 443 : 80, ''];
        }
        if ($ips === []) {
            throw new RuntimeException('Alamat sumber PDF tidak dapat ditemukan.');
        }
        foreach ($ips as $ip) {
            // @phpstan-ignore identical.alwaysFalse (Valid DNS IP literals may still be rejected by GLOBAL_RANGE.)
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false
                || str_starts_with(strtolower($ip), '::ffff:')) {
                throw new RuntimeException('Tautan PDF tidak boleh mengakses jaringan privat.');
            }
        }

        return [$host, $parts['scheme'] === 'https' ? 443 : 80, $ips[0]];
    }

    /** @return list<string> */
    protected function resolveHost(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        $ips = [];
        foreach ($records ?: [] as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($ip)) {
                $ips[] = $ip;
            }
        }

        return array_values(array_unique($ips));
    }
}
