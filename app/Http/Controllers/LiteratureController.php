<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\PruneVectorIndex;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Services\Academic\CitationFormatter;
use App\Services\Academic\OpenAlexFullTextService;
use App\Services\Academic\OpenAlexService;
use App\Services\Academic\PaperIdentity;
use App\Services\Academic\ProjectPaperMetadata;
use App\Services\Academic\ReferenceExporter;
use App\Services\AI\ProjectResearchResults;
use App\Services\Documents\EvidenceInvalidationService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Mengelola koleksi literatur, metadata khusus proyek, pencarian akademik, dan daftar pustaka. */
class LiteratureController extends Controller
{
    // Tautan bagian lama kembali ke koleksi pada halaman proyek.
    public function index(ResearchProject $project): RedirectResponse
    {
        Gate::authorize('view', $project);

        return redirect()->to(route('projects.show', $project).'#project-literature');
    }

    public function destroy(ResearchProject $project, Request $request, EvidenceInvalidationService $evidenceInvalidation): RedirectResponse
    {
        Gate::authorize('update', $project);
        $input = $request->validate([
            'paper_ids' => ['required', 'array', 'min:1', 'max:'.config('ai.max_papers', 20)],
            'paper_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);
        $ids = array_map('intval', $input['paper_ids']);
        DB::transaction(function () use ($project, $request, $ids, $evidenceInvalidation): void {
            $locked = ResearchProject::query()->lockForUpdate()->findOrFail($project->id);
            if ($locked->runs()->blocking()->exists()) {
                throw ValidationException::withMessages(['workflow' => 'Artikel tidak dapat dihapus saat permintaan AI masih berjalan.']);
            }
            $ownedIds = $locked->projectPapers()->whereIn('paper_id', $ids)->lockForUpdate()->pluck('paper_id')->all();
            abort_unless(count($ownedIds) === count($ids), 404);
            $documents = $locked->documents()->whereIn('paper_id', $ids)->with('chunks')->lockForUpdate()->get();
            $documentIds = $documents->modelKeys();
            $chunkIds = $documents->flatMap(fn ($document) => $document->chunks->modelKeys())->all();
            $selectedEvidence = fn ($query) => $query->whereIn('paper_id', $ids)->orWhereIn('document_id', $documentIds)->orWhereIn('chunk_id', $chunkIds);
            foreach ($locked->claims()->whereHas('evidence', fn ($query) => $query->where($selectedEvidence))->get() as $claim) {
                $claim->update(['verification_status' => 'needs_human_review']);
                $claim->evidence()->where($selectedEvidence)->delete();
            }
            foreach ($locked->gaps()->get() as $gap) {
                $evidence = $gap->supporting_evidence ?? [];
                $references = collect(is_array($evidence['references'] ?? null) ? $evidence['references'] : [])->filter(fn ($reference): bool => is_array($reference));
                $paperIds = collect(is_array($evidence['paper_ids'] ?? null) ? $evidence['paper_ids'] : [])->merge($references->pluck('paper_id'));
                if ($paperIds->intersect($ids)->isNotEmpty() || $references->pluck('document_id')->intersect($documentIds)->isNotEmpty() || $references->pluck('chunk_id')->intersect($chunkIds)->isNotEmpty()) {
                    $gap->delete();
                }
            }
            foreach ($locked->messages()->where('role', 'assistant')->get() as $message) {
                $references = collect($message->source_references ?? [])->filter(fn ($reference): bool => is_array($reference));
                if ($references->pluck('paper_id')->intersect($ids)->isNotEmpty() || $references->pluck('document_id')->intersect($documentIds)->isNotEmpty() || $references->pluck('chunk_id')->intersect($chunkIds)->isNotEmpty()) {
                    $message->update(['evidence_status' => 'needs_human_review', 'error_message' => 'Artikel sumber dihapus dari koleksi. Kutipan historis perlu ditinjau ulang.']);
                }
            }
            foreach ($documents as $document) {
                $evidenceInvalidation->invalidate($document);
                $document->delete();
                PruneVectorIndex::dispatch($project->id, $document->id)->afterCommit();
            }
            $locked->analyses()->whereIn('paper_id', $ids)->delete();
            $locked->papers()->detach($ids);
            $locked->history()->create(['user_id' => $request->user()?->id, 'action' => 'literature_removed', 'payload' => ['paper_ids' => $ids]]);
            $paths = $documents->pluck('storage_path')->all();
            if ($paths !== []) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($paths));
            }
        });

        return redirect()->to(route('projects.show', $project).'#project-literature')->with('status', count($ids).' artikel beserta PDF dan analisisnya dihapus dari koleksi. Hasil yang bergantung pada sumber tersebut perlu ditinjau ulang.');
    }

    public function show(ResearchProject $project, Paper $paper, ProjectPaperMetadata $metadata, ProjectResearchResults $results): View
    {
        Gate::authorize('view', $project);
        abort_unless($project->papers()->whereKey($paper->id)->exists(), 404);
        $paper = $metadata->apply($paper, $project);
        $document = $project->documents()->where('paper_id', $paper->id)->latest('id')->first();
        $documentAvailable = $document && Storage::disk('local')->exists($document->storage_path);
        $fullTextPaperIds = $project->documents()->where('extraction_status', 'indexed')->whereHas('chunks')->pluck('paper_id')->unique()->all();
        $collectionLocked = $project->runs()->blocking()->exists();
        $aiBusy = $collectionLocked;
        $resultData = $results->forProject($project);
        $actionRuns = $resultData['actionRuns'];
        $analysis = $resultData['analysesByPaper']->get($paper->id);
        $paperGaps = $resultData['gaps']->filter(function ($gap) use ($paper): bool {
            $evidence = $gap->supporting_evidence ?? [];
            $ids = is_array($evidence['paper_ids'] ?? null) ? $evidence['paper_ids'] : [];
            $references = is_array($evidence['references'] ?? null) ? $evidence['references'] : [];

            return collect($ids)->merge(collect($references)->filter(fn ($reference): bool => is_array($reference))->pluck('paper_id'))->contains($paper->id);
        });
        $sourceUrl = $paper->source_url;
        $parts = $sourceUrl ? parse_url($sourceUrl) : false;
        if ($parts === false || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            $sourceUrl = null;
        }

        return view('research.paper-show', compact('project', 'paper', 'document', 'documentAvailable', 'fullTextPaperIds', 'collectionLocked', 'sourceUrl', 'aiBusy', 'actionRuns', 'analysis', 'paperGaps'));
    }

    public function fetchPdf(ResearchProject $project, Paper $paper, OpenAlexService $openalex, OpenAlexFullTextService $fullText): RedirectResponse
    {
        Gate::authorize('update', $project);
        abort_unless($project->papers()->whereKey($paper->id)->exists(), 404);
        if ($project->research_mode !== 'online' || ! $paper->openalex_id) {
            throw ValidationException::withMessages(['pdf' => 'Artikel ini memerlukan unggahan PDF lengkap.']);
        }
        if ($project->runs()->blocking()->exists()) {
            throw ValidationException::withMessages(['pdf' => 'Tunggu permintaan AI selesai sebelum mengambil PDF.']);
        }
        try {
            if (! $paper->pdf_url) {
                $record = $openalex->work(basename($paper->openalex_id));
                $paper->update(['pdf_url' => $record['pdf_url']]);
            }
            $fullText->enqueue($project, $paper);
        } catch (\Throwable $exception) {
            return back()->withErrors(['pdf' => $exception->getMessage()]);
        }

        return back()->with('status', 'PDF sedang diambil dan diindeks. Analisis memakai teks lengkap setelah proses selesai.');
    }

    // Buka formulir metadata hanya jika artikel memang berada dalam proyek.
    public function edit(ResearchProject $project, Paper $paper, ProjectPaperMetadata $metadata): View
    {
        Gate::authorize('update', $project);
        abort_unless($project->papers()->whereKey($paper->id)->exists(), 404);

        return view('research.paper-edit', ['project' => $project, 'paper' => $metadata->apply($paper, $project), 'activeRun' => $project->runs()->blocking()->exists()]);
    }

    // Validasi metadata, normalisasi penulis/DOI, lalu simpan override dan riwayat dalam satu transaksi.
    public function update(ResearchProject $project, Paper $paper, Request $request, ProjectPaperMetadata $metadata): RedirectResponse
    {
        Gate::authorize('update', $project);
        abort_unless($project->papers()->whereKey($paper->id)->exists(), 404);
        $input = $request->validate([
            'title' => ['required', 'string', 'max:2000'],
            'allow_same_title' => ['sometimes', 'boolean'],
            'authors' => ['nullable', 'string', 'max:25500'],
            'publication_year' => ['nullable', 'integer', 'min:1500', 'max:'.(now()->year + 1)],
            'doi' => ['nullable', 'string', 'max:255', function (string $attribute, mixed $value, Closure $fail): void {
                if (OpenAlexService::normalizeDoi(is_string($value) ? $value : null) === null) {
                    $fail('DOI harus berupa 10.xxxx/identitas atau tautan https://doi.org/ yang valid.');
                }
            }],
            'journal_name' => ['nullable', 'string', 'max:255'],
            'source_url' => ['nullable', 'string', 'max:4000', 'url:http,https', function (string $attribute, mixed $value, Closure $fail): void {
                $parts = is_string($value) ? parse_url($value) : false;
                if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
                    $fail('URL sumber harus berupa tautan HTTP/HTTPS tanpa kredensial.');
                }
            }],
            'volume' => ['nullable', 'string', 'max:50'],
            'issue' => ['nullable', 'string', 'max:50'],
            'pages' => ['nullable', 'string', 'max:80'],
        ], [], ['title' => 'judul', 'authors' => 'penulis', 'publication_year' => 'tahun terbit', 'journal_name' => 'jurnal', 'source_url' => 'URL sumber', 'volume' => 'volume', 'issue' => 'nomor', 'pages' => 'halaman']);
        // Pisahkan satu nama per baris, rapikan spasi, lalu tolak daftar terlalu panjang dan karakter kontrol.
        $authors = array_values(array_filter(array_map('trim', preg_split('/\R/u', $input['authors'] ?? '') ?: []), fn (string $name): bool => $name !== ''));
        if (count($authors) > 100 || collect($authors)->contains(fn (string $name): bool => mb_strlen($name) > 255 || preg_match('/[\x00-\x1F\x7F]/u', $name) === 1)) {
            throw ValidationException::withMessages(['authors' => 'Isi satu penulis per baris, maksimal 100 penulis dan 255 karakter per nama.']);
        }
        $input['authors'] = $authors;
        $input['doi'] = OpenAlexService::normalizeDoi($input['doi'] ?? null);
        $input['publication_year'] = isset($input['publication_year']) ? (int) $input['publication_year'] : null;
        // Tandai sebagai suntingan manusia; status ini tidak mengklaim verifikasi eksternal.
        $input['metadata_source'] = 'user_reviewed';
        $input['metadata_verification_status'] = 'metadata_human_reviewed';
        // Kunci proyek dan relasi agar koreksi tidak berlomba dengan workflow yang memakai metadata lama.
        unset($input['allow_same_title']);
        DB::transaction(function () use ($project, $paper, $request, $input, $metadata): void {
            $locked = ResearchProject::query()->lockForUpdate()->findOrFail($project->id);
            if ($locked->runs()->blocking()->lockForUpdate()->first() !== null) {
                throw ValidationException::withMessages(['workflow' => 'Metadata tidak dapat diubah saat alur riset masih berjalan. Selesaikan atau batalkan alur terlebih dahulu.']);
            }
            $entry = $locked->projectPapers()->where('paper_id', $paper->id)->lockForUpdate()->firstOrFail();
            $match = PaperIdentity::match($metadata->forProject($locked)->except([$paper->id]), $input);
            if ($match && $match['field'] === 'doi') {
                throw ValidationException::withMessages(['doi' => 'DOI ini sudah digunakan oleh artikel lain dalam koleksi. Periksa kembali DOI sumber.']);
            }
            if ($match && ! $request->boolean('allow_same_title')) {
                throw ValidationException::withMessages(['title_confirmation' => 'Sudah ada artikel berjudul sama dalam koleksi. Pastikan keduanya merupakan karya yang berbeda.']);
            }
            $previous = $entry->metadata_overrides;
            // Ubah hanya pivot proyek-artikel dan simpan audit sebelum/sesudah; metadata global tetap utuh.
            $entry->update(['metadata_overrides' => $input]);
            $locked->history()->create(['user_id' => $request->user()?->id, 'action' => 'paper_metadata_updated', 'payload' => ['paper_id' => $paper->id, 'before' => $previous, 'after' => $input]]);
        });

        return to_route('projects.literature.show', [$project, $paper])->with('status', 'Metadata artikel diperbarui untuk proyek ini. Hasil lama tetap memerlukan tinjauan; metadata belum diverifikasi secara eksternal.');
    }

    // Format dan urutkan referensi APA/IEEE untuk tampilan atau unduhan teks.
    public function references(ResearchProject $project, Request $request, ProjectPaperMetadata $metadata, CitationFormatter $formatter, ReferenceExporter $exporter): View|Response
    {
        Gate::authorize('view', $project);
        $input = $request->validate([
            'style' => ['nullable', 'in:apa,ieee'],
            'download' => ['nullable', 'boolean'],
            'format' => ['nullable', 'in:bibtex,ris'],
        ]);
        $style = $input['style'] ?? 'apa';
        // Terapkan metadata khusus proyek sebelum pengurutan sehingga daftar dan tautan edit tetap sejalan.
        $papers = $metadata->forProject($project)
            ->sortBy(fn (Paper $paper): string => mb_strtolower($style === 'apa' ? $formatter->format($paper, $style) : $paper->title))->values();
        if (isset($input['format'])) {
            $bibtex = $input['format'] === 'bibtex';
            $separator = $bibtex ? "\n" : "\r\n";
            $extension = $bibtex ? 'bib' : 'ris';
            $records = $papers->map(fn (Paper $paper): string => $bibtex ? $exporter->bibtex($paper) : $exporter->ris($paper));

            return response($records->implode($separator.$separator).$separator, 200, [
                'Content-Type' => ($bibtex ? 'application/x-bibtex' : 'application/x-research-info-systems').'; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="daftar-pustaka-'.$project->id.'.'.$extension.'"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]);
        }
        $citations = $papers->map(fn (Paper $paper): string => $formatter->format($paper, $style));
        // Unduhan memakai teks UTF-8 dan nomor urut IEEE sesuai urutan tampilan.
        if ($request->boolean('download')) {
            $lines = $citations->map(fn (string $citation, int $index): string => $style === 'ieee' ? '['.($index + 1).'] '.$citation : $citation);

            return response($lines->implode("\n\n")."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="daftar-pustaka-'.$project->id.'-'.$style.'.txt"', 'X-Content-Type-Options' => 'nosniff']);
        }

        return view('research.bibliography', compact('project', 'papers', 'citations', 'style'));
    }

    // Cari metadata OpenAlex hanya saat mode online dan workflow tidak sedang aktif.
    public function search(ResearchProject $project, Request $request, OpenAlexService $openalex, OpenAlexFullTextService $fullText): RedirectResponse
    {
        Gate::authorize('update', $project);
        $input = $request->validate(['query' => 'required|string|max:500', 'year_from' => 'nullable|integer|min:1500|max:'.(now()->year + 1), 'year_to' => 'nullable|integer|min:1500|max:'.(now()->year + 1).'|gte:year_from']);
        if ($project->runs()->blocking()->exists()) {
            return back()->withInput()->withErrors(['query' => 'Penelusuran literatur tidak dapat mengubah koleksi saat alur riset masih berjalan.']);
        }
        // Mode offline tidak boleh menghubungi sumber akademik eksternal.
        if ($project->research_mode === 'offline') {
            return redirect()->to(route('projects.show', $project).'#project-literature')->withErrors(['query' => 'Proyek luring hanya menggunakan PDF lokal. Ubah mode proyek untuk penelusuran OpenAlex.']);
        }
        try {
            // Gunakan rentang tahun dari formulir atau pengaturan proyek; service menangani kapasitas dan deduplikasi.
            $records = $openalex->search($input['query'], isset($input['year_from']) ? (int) $input['year_from'] : $project->year_from, isset($input['year_to']) ? (int) $input['year_to'] : $project->year_to, $project->target_papers, true);
            $records = $fullText->availableRecords($records);
            $ids = $openalex->save($project, $records);
            $queued = 0;
            foreach ($project->papers()->whereKey($ids)->whereNotNull('pdf_url')->whereDoesntHave('documents', fn ($query) => $query->where('project_id', $project->id))->get() as $paper) {
                $fullText->enqueue($project, $paper);
                $queued++;
            }
        } catch (\Throwable $exception) {
            return back()->withInput()->withErrors(['query' => $exception->getMessage()]);
        }

        return redirect()->to(route('projects.show', $project).'#project-literature')->with('status', $queued ? $queued.' PDF masuk antrean unduh dan indeks.' : 'Tidak ada PDF baru untuk diunduh.');
    }
}
