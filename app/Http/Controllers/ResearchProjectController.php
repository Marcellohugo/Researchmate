<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectRequest;
use App\Jobs\PruneVectorIndex;
use App\Models\DraftAssessment;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Models\User;
use App\Services\Academic\ProjectPaperMetadata;
use App\Services\AI\ProjectResearchResults;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Mengelola proyek milik pengguna beserta pengaturan, riwayat, duplikasi, dan pembersihan berkas. */
class ResearchProjectController extends Controller
{
    // Periksa hak pembuatan sebelum membuka formulir proyek baru.
    public function create(): View
    {
        Gate::authorize('create', ResearchProject::class);

        return view('projects.create');
    }

    // Simpan proyek dan aksi created secara atomik dari input yang telah divalidasi.
    public function store(ProjectRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        // Pembuatan proyek dan riwayat harus berhasil bersama atau sama-sama dibatalkan.
        $project = DB::transaction(function () use ($request, $user): ResearchProject {
            $project = $user->projects()->create($request->validated());
            $project->history()->create([
                'user_id' => $user->id,
                'action' => 'created',
                'payload' => $request->validated(),
            ]);

            return $project;
        });

        return to_route('projects.show', $project)->with('status', 'Proyek riset berhasil dibuat.');
    }

    // Pengaturan dan koleksi literatur berada dalam satu ruang proyek.
    public function show(ResearchProject $project, ProjectPaperMetadata $metadata, ProjectResearchResults $results): View
    {
        Gate::authorize('view', $project);
        $project->loadCount([
            'papers', 'documents',
            'papers as selected_papers_count' => fn ($query) => $query->where('project_papers.is_selected', true),
            'artifacts as reports_count' => fn ($query) => $query->whereIn('artifact_type', ['markdown_report', 'word_report', 'pdf_report']),
            'runs as review_count' => fn ($query) => $query->where('workflow_state->action', 'reviewing')->where('status', 'completed'),
        ]);
        $projectEditLocked = $project->runs()->blocking()->exists();

        $papers = $project->papers()->orderByPivot('relevance_score', 'desc')->get()->map(fn (Paper $paper): Paper => $metadata->apply($paper, $project));
        $paperIds = $papers->pluck('id')->all();
        $ownedPaperIds = array_fill_keys($paperIds, true);
        $latestRun = $project->runs()->latest('id')->first();
        $resultData = $results->forProject($project);
        $analysesByPaper = $resultData['analysesByPaper'];
        $gaps = $resultData['gaps'];
        $latestActions = $resultData['latestActions'];
        $review = $latestActions->get('reviewing');
        $reviewerCount = $review ? DraftAssessment::where('run_id', $review->id)->count() : 0;
        $actionRuns = $resultData['actionRuns'];
        $aiBusy = $projectEditLocked;
        $gapsByPaper = $papers->mapWithKeys(fn (Paper $paper): array => [$paper->id => collect()]);
        $unassignedGaps = collect();
        foreach ($gaps as $gap) {
            $evidence = $gap->supporting_evidence ?? [];
            $explicitIds = is_array($evidence['paper_ids'] ?? null) ? $evidence['paper_ids'] : [];
            $references = is_array($evidence['references'] ?? null) ? $evidence['references'] : [];
            $linkedIds = collect($explicitIds)->merge(collect($references)->filter(fn (mixed $reference): bool => is_array($reference))->pluck('paper_id'))
                ->filter(fn (mixed $id): bool => (is_int($id) || (is_string($id) && ctype_digit($id))) && isset($ownedPaperIds[$id]))
                ->map(fn (int|string $id): int => (int) $id)->unique();
            if ($linkedIds->isEmpty()) {
                $unassignedGaps->push($gap);
            }
            foreach ($linkedIds as $paperId) {
                $gapsByPaper->get($paperId)->push($gap);
            }
        }
        $documents = $project->documents()->with('paper')->latest('id')->get();
        $fullTextPaperIds = $project->documents()->where('extraction_status', 'indexed')->whereHas('chunks')->pluck('paper_id')->unique()->all();

        return view('projects.show', compact('project', 'projectEditLocked', 'papers', 'documents', 'fullTextPaperIds', 'latestRun', 'analysesByPaper', 'gapsByPaper', 'unassignedGaps', 'latestActions', 'actionRuns', 'aiBusy', 'reviewerCount'));
    }

    // Tautan lama kembali ke pengaturan langsung di ruang proyek setelah pemeriksaan kepemilikan.
    public function edit(ResearchProject $project): RedirectResponse
    {
        Gate::authorize('update', $project);

        return to_route('projects.show', $project);
    }

    // Kunci proyek, tolak perubahan saat workflow aktif, lalu rekam nilai sebelum dan sesudah.
    public function update(ProjectRequest $request, ResearchProject $project): RedirectResponse
    {
        Gate::authorize('update', $project);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        DB::transaction(function () use ($request, $project, $user): void {
            $locked = ResearchProject::query()->lockForUpdate()->findOrFail($project->id);
            if ($locked->runs()->blocking()->exists()) {
                throw ValidationException::withMessages(['workflow' => 'Pengaturan proyek tidak dapat diubah saat alur riset masih berjalan.']);
            }
            // Catat hanya kolom tervalidasi agar riwayat merekam perubahan yang benar-benar diizinkan.
            $previous = $locked->only(array_keys($request->validated()));
            $locked->update($request->validated());
            $locked->history()->create([
                'user_id' => $user->id,
                'action' => 'updated',
                'payload' => ['before' => $previous, 'after' => $request->validated()],
            ]);
        });

        return to_route('projects.show', $project)->with('status', 'Proyek riset berhasil diperbarui.');
    }

    // Hapus proyek dan antrekan pembersihan indeks; hapus berkas privat setelah transaksi berhasil.
    public function destroy(ResearchProject $project): RedirectResponse
    {
        Gate::authorize('delete', $project);
        DB::transaction(function () use ($project): void {
            // Ambil path sebelum cascade menghapus relasi, kemudian jadwalkan pembersihan hanya setelah commit.
            $paths = $project->documents()->pluck('storage_path')->merge($project->artifacts()->pluck('storage_path'))->all();
            $project->delete();
            PruneVectorIndex::dispatch($project->id)->afterCommit();
            // Berkas tidak dapat di-rollback oleh database; hapus hanya setelah penghapusan proyek tersimpan.
            DB::afterCommit(function () use ($paths): void {
                foreach ($paths as $path) {
                    if (! Storage::disk('local')->delete($path)) {
                        Log::warning('Berkas proyek yang dihapus belum dapat dibersihkan.', ['storage_path' => $path]);
                    }
                }
            });
        });

        return to_route('dashboard')->with('status', 'Proyek riset berhasil dihapus.');
    }

    // Salin pengaturan ke proyek draf baru tanpa menyalin dokumen atau hasil riset.
    public function duplicate(Request $request, ResearchProject $project): RedirectResponse
    {
        Gate::authorize('view', $project);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $copy = DB::transaction(function () use ($project, $user): ResearchProject {
            // Kosongkan relasi salinan dan kembalikan status draf agar hasil proyek lama tidak ikut terbawa.
            $copy = $project->replicate()->setRelations([]);
            $copy->title = mb_substr($project->title, 0, 240).' (salinan)';
            $copy->status = 'draft';
            $copy->save();
            $copy->history()->create([
                'user_id' => $user->id,
                'action' => 'duplicated',
                'payload' => ['source_project_id' => $project->id],
            ]);

            return $copy;
        });

        return to_route('projects.show', $copy)->with('status', 'Pengaturan proyek berhasil disalin tanpa dokumen atau hasil riset.');
    }
}
