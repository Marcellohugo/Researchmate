<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\RunResearchWorkflow;
use App\Models\ResearchProject;
use App\Services\AI\WorkflowStateManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Menghubungkan aksi pengguna dengan checkpoint workflow dan antrean eksekusi agen. */
class ResearchWorkflowController extends Controller
{
    // Suntikkan pengelola transisi status workflow.
    public function __construct(private WorkflowStateManager $states) {}

    // Mulai run baru yang diizinkan lalu antrekan tahap pertamanya.
    public function start(ResearchProject $project): RedirectResponse
    {
        Gate::authorize('update', $project);
        $run = $this->states->start($project);
        RunResearchWorkflow::dispatch($run->id);

        return redirect()->to(route('projects.show', $project).'#project-literature')->with('status', 'Alur riset masuk antrean.');
    }

    // Pulihkan run dari checkpoint terakhir dan antrekan eksekusinya.
    public function resume(ResearchProject $project): RedirectResponse
    {
        Gate::authorize('update', $project);
        $run = $this->states->resume($project);
        RunResearchWorkflow::dispatch($run->id);

        return redirect()->to(route('projects.show', $project).'#project-literature')->with('status', 'Alur dilanjutkan dari tahap terakhir yang tersimpan.');
    }

    // Validasi daftar ID unik dan batas pilihan sebelum menyimpan seleksi dan melanjutkan analisis.
    public function select(ResearchProject $project, Request $request): RedirectResponse
    {
        Gate::authorize('update', $project);
        $input = $request->validate(['paper_ids' => 'required|array|min:1|max:'.(int) config('ai.max_papers', 20), 'paper_ids.*' => 'required|integer|distinct']);
        $run = $this->states->select($project, array_values(array_map('intval', $input['paper_ids'])));
        RunResearchWorkflow::dispatch($run->id);

        return redirect()->to(route('projects.show', $project).'#project-literature')->with('status', 'Pemilihan artikel tersimpan. Analisis masuk antrean.');
    }

    // Wajibkan persetujuan eksplisit sebelum menandai hasil siap diekspor.
    public function approve(ResearchProject $project, Request $request): RedirectResponse
    {
        Gate::authorize('update', $project);
        $request->validate(['approval' => 'accepted']);
        $this->states->approve($project);

        return redirect()->to(route('projects.show', $project).'#project-literature')->with('status', 'Persetujuan manusia tersimpan. Hasil riset siap diekspor.');
    }

    // Batalkan workflow dengan mempertahankan hasil tahap yang sudah selesai.
    public function cancel(ResearchProject $project): RedirectResponse
    {
        Gate::authorize('update', $project);
        $this->states->cancel($project);

        return redirect()->to(route('projects.show', $project).'#project-literature')->with('status', 'Alur dibatalkan. Hasil tahap yang selesai tetap tersimpan.');
    }
}
