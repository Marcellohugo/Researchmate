<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PaperChunk;
use App\Models\ResearchArtifact;
use App\Models\ResearchProject;
use App\Models\ResearchRun;
use App\Services\AI\ProjectResearchResults;
use App\Services\Reports\DraftChecks;
use App\Services\Reports\DraftEvidence;
use App\Services\Reports\ReportDocumentRenderer;
use App\Services\Reports\ResearchReportContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Menyajikan analisis dan bukti run terbaru serta menyimpan dan mengunduh laporan privat. */
class ResearchResultsController extends Controller
{
    // Tautan bagian lama kembali ke koleksi dalam halaman proyek yang sama.
    public function matrix(ResearchProject $project): RedirectResponse
    {
        Gate::authorize('view', $project);

        return redirect()->to(route('projects.show', $project).'#project-literature');
    }

    public function review(ResearchProject $project, ResearchRun $run, Request $request, ResearchReportContent $content, ReportDocumentRenderer $renderer, ProjectResearchResults $results, ?string $format = null): View|Response
    {
        Gate::authorize('view', $project);
        $report = DraftEvidence::report($run);
        if ($format !== null) {
            $report = DraftChecks::forDownload($report);
            $extension = $format === 'markdown' ? 'md' : $format;
            $bytes = $format === 'markdown' ? $content->markdown($report) : $renderer->render($report, $format);
            $mime = match ($format) {
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'pdf' => 'application/pdf', 'markdown' => 'text/markdown; charset=UTF-8',
                default => abort(404),
            };

            return response($bytes, 200, ['Content-Type' => $mime, 'Content-Disposition' => 'attachment; filename="tinjauan-pustaka-'.$project->id.'-'.$run->id.'.'.$extension.'"', 'Cache-Control' => 'private, no-store']);
        }
        $citations = DraftEvidence::citations($report);
        $chunkIds = array_column($citations, 'chunk');
        $availableChunks = PaperChunk::whereIn('id', $chunkIds)->whereHas('document', fn ($q) => $q->where('project_id', $project->id))
            ->get(['id', 'document_id', 'page_number'])->keyBy('id');

        $pendingCount = $results->forProject($project)['pendingCount'];
        $flags = DraftChecks::inspect($report);
        $drafts = $project->runs()->where('status', 'completed')->where('workflow_state->action', 'reviewing')
            ->whereNotNull('workflow_state->reviewing')->orderBy('id')->get(['id', 'finished_at', 'created_at']);
        $comparison = null;
        if ($request->has('compare')) {
            $otherId = filter_var($request->query('compare'), FILTER_VALIDATE_INT);
            abort_unless($otherId && $otherId !== $run->id && $drafts->contains('id', $otherId), 404);
            $other = $project->runs()->findOrFail($otherId);
            $comparison = $otherId < $run->id ? [$other, $run] : [$run, $other];
        }

        return view('research.review', compact('project', 'run', 'report', 'availableChunks', 'citations', 'pendingCount', 'flags', 'drafts', 'comparison'));
    }

    // Izinkan ekspor setelah verifikasi, render format terpilih, dan bersihkan berkas jika pencatatan gagal.
    public function export(ResearchProject $project, Request $request, ResearchReportContent $content, ReportDocumentRenderer $renderer): RedirectResponse
    {
        Gate::authorize('view', $project);
        $input = $request->validate(['format' => 'nullable|in:markdown,docx,pdf', 'citation_style' => 'nullable|in:apa,ieee']);
        $run = $project->runs()->latest('id')->first();
        if ($run === null || ! in_array($run->status, ['awaiting_approval', 'completed'], true)) {
            return back()->withErrors(['report' => 'Selesaikan verifikasi sebelum mengekspor laporan.']);
        }
        $format = $input['format'] ?? 'markdown';
        $style = $input['citation_style'] ?? 'apa';
        $report = data_get($run->workflow_state, 'action') === 'reviewing'
            ? DraftChecks::forDownload(DraftEvidence::report($run)) : $content->build($project, $run, $style);
        // Gunakan satu struktur isi laporan untuk Markdown maupun renderer DOCX/PDF.
        $bytes = $format === 'markdown' ? $content->markdown($report) : $renderer->render($report, $format);
        $extension = $format === 'markdown' ? 'md' : $format;
        // Path privat dipisahkan per pengguna/proyek dan memakai UUID agar nama berkas tidak berasal dari input.
        $path = 'users/'.$project->user_id.'/projects/'.$project->id.'/reports/'.Str::uuid().'.'.$extension;
        if (! Storage::disk('local')->put($path, $bytes)) {
            throw new \RuntimeException('Laporan tidak dapat disimpan pada penyimpanan privat.');
        }
        try {
            $project->artifacts()->create(['run_id' => $run->id, 'title' => $report['title'], 'artifact_type' => match ($format) {
                'docx' => 'word_report', 'pdf' => 'pdf_report', default => 'markdown_report',
            }, 'storage_path' => $path]);
        } catch (\Throwable $exception) {
            // Jika metadata artefak gagal disimpan, hapus berkas yang sudah dibuat agar tidak menjadi berkas yatim.
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return redirect()->to(route('projects.show', $project).'#project-literature')->with('status', 'Laporan '.match ($format) {
            'docx' => 'Word', 'pdf' => 'PDF', default => 'Markdown',
        }.' tersimpan pada penyimpanan privat.');
    }

    // Validasi pemilik, jenis artefak, pola path privat, dan keberadaan berkas sebelum streaming.
    public function download(ResearchProject $project, ResearchArtifact $artifact): StreamedResponse
    {
        Gate::authorize('view', $project);
        abort_unless($artifact->project_id === $project->id, 404);
        [$extension, $mime] = match ($artifact->artifact_type) {
            'markdown_report' => ['md', 'text/markdown; charset=UTF-8'],
            'word_report' => ['docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'pdf_report' => ['pdf', 'application/pdf'],
            default => abort(404),
        };
        // Batasi unduhan pada direktori proyek dan pola UUID berekstensi sesuai jenis artefak.
        $prefix = 'users/'.$project->user_id.'/projects/'.$project->id.'/reports/';
        abort_unless(str_starts_with($artifact->storage_path, $prefix) && preg_match('/^[a-f0-9-]{36}\\.'.preg_quote($extension, '/').'$/', substr($artifact->storage_path, strlen($prefix))) === 1, 404);
        abort_unless(Storage::disk('local')->exists($artifact->storage_path), 404);

        return Storage::disk('local')->download($artifact->storage_path, (Str::slug($artifact->title ?: $project->title) ?: 'laporan-riset').'.'.$extension, ['Content-Type' => $mime]);
    }

    // Tampilkan potongan asli hanya jika dokumennya berada dalam proyek yang boleh dilihat.
    public function evidence(ResearchProject $project, PaperChunk $chunk, Request $request): View
    {
        Gate::authorize('view', $project);
        abort_unless($chunk->document->project_id === $project->id, 404);

        $reviewUrl = null;
        $citation = $request->integer('citation');
        if ($citation > 0 && $request->integer('review') > 0) {
            $review = $project->runs()->whereKey($request->integer('review'))->where('status', 'completed')
                ->where('workflow_state->action', 'reviewing')->first();
            $citations = $review ? DraftEvidence::citations(DraftEvidence::report($review)) : [];
            if ($review && ($citations[$citation]['chunk'] ?? null) === $chunk->id) {
                $reviewUrl = route('projects.reviews.show', [$project, $review]).'#review-evidence-'.$citation;
                $section = filter_var($request->query('section'), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
                $line = filter_var($request->query('line'), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
                $paragraph = $review->workflow_state['reviewing']['sections'][$section]['paragraphs'][$line] ?? '';
                if ($section !== null && $line !== null && str_contains($paragraph, '[B'.$citation.']')) {
                    $reviewUrl = route('projects.reviews.show', [$project, $review]).'#review-claim-'.$section.'-'.$line;
                }
            }
        }

        return view('research.evidence', compact('project', 'chunk', 'reviewUrl'));
    }
}
