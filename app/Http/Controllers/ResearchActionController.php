<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ResearchProject;
use App\Models\ResearchRun;
use App\Services\AI\IndependentResearchActions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ResearchActionController extends Controller
{
    public function store(ResearchProject $project, Request $request, IndependentResearchActions $actions): RedirectResponse
    {
        Gate::authorize('update', $project);
        $input = $request->validate([
            'action' => ['required', Rule::in(IndependentResearchActions::ACTIONS)],
            'paper_id' => ['nullable', 'integer', Rule::requiredIf($request->input('action') === 'analyzing' && ! $request->has('paper_ids'))],
            'paper_ids' => ['sometimes', 'array', 'min:1', 'max:'.(int) config('ai.max_papers', 20)],
            'paper_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $ids = isset($input['paper_ids']) ? array_values(array_map('intval', $input['paper_ids'])) : null;
        if ($input['action'] === 'analyzing' && isset($input['paper_id'])) {
            if ($ids !== null && $ids !== [(int) $input['paper_id']]) {
                throw ValidationException::withMessages(['paper_ids' => 'Pilih artikel melalui satu daftar.']);
            }
            $ids = [(int) $input['paper_id']];
        }
        $actions->start($project, $input['action'], $ids);

        if ($input['action'] === 'reviewing') {
            return redirect()->to(route('projects.show', $project).'#project-review')->with('status', 'Tinjauan pustaka masuk antrean.');
        }
        if ($input['action'] === 'analyzing' && count($ids ?? []) > 1) {
            return redirect()->to(route('projects.show', $project).'#project-literature')->with('status', count($ids).' artikel masuk antrean analisis.');
        }

        return redirect()->to(route('projects.show', $project).'#project-literature')->with('status', 'Aksi AI masuk antrean. Hanya aksi yang Anda pilih yang akan dijalankan.');
    }

    public function retry(ResearchProject $project, ResearchRun $run, IndependentResearchActions $actions): RedirectResponse
    {
        $this->authorizeRun($project, $run);
        if ($run->status !== 'failed') {
            throw ValidationException::withMessages(['ai' => 'Hanya aksi yang gagal yang dapat dicoba lagi.']);
        }
        $action = $run->workflow_state['action'];
        $actions->start($project, $action, $action === 'reviewing' ? null : ($run->workflow_state['paper_ids'] ?? []));

        return redirect()->to(route('projects.show', $project).'#project-literature')->with('status', 'Aksi dicoba kembali dengan sumber terkini. Hasil sebelumnya tetap tersimpan.');
    }

    public function cancel(ResearchProject $project, ResearchRun $run): RedirectResponse
    {
        $this->authorizeRun($project, $run);
        DB::transaction(function () use ($project, $run): void {
            ResearchProject::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            // Jika artikel aktif berganti sejak halaman dimuat, hentikan hanya antrean yang sama.
            $batchId = data_get($run->workflow_state, 'analysis_batch.id');
            $locked = $project->runs()->when($batchId,
                fn ($query) => $query->where('workflow_state->analysis_batch->id', $batchId)->latest('id'),
                fn ($query) => $query->whereKey($run->id)
            )->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, ['completed', 'cancelled', 'failed'], true)) {
                throw ValidationException::withMessages(['ai' => 'Aksi ini sudah berhenti.']);
            }
            $locked->update(['status' => 'cancelled', 'finished_at' => now()]);
        });

        return redirect()->to(route('projects.show', $project).'#project-literature')->with('status', 'Aksi dihentikan. Hasil yang sudah tersimpan tetap tersedia.');
    }

    private function authorizeRun(ResearchProject $project, ResearchRun $run): void
    {
        Gate::authorize('update', $project);
        abort_unless($run->project_id === $project->id && ($run->workflow_state['execution_mode'] ?? null) === 'independent', 404);
    }
}
