<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\ResearchProject;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/** Komponen monitor yang memperbarui status langkah agen untuk satu proyek dengan otorisasi tiap render. */
class AgentMonitor extends Component
{
    public ResearchProject $project;

    // Periksa izin melihat proyek sebelum menyimpan model ke properti komponen.
    public function mount(ResearchProject $project): void
    {
        Gate::authorize('view', $project);
        $this->project = $project;
    }

    // Periksa ulang izin dan muat status agen tanpa payload riwayat atau pemanggilan alat.
    public function render(): View
    {
        Gate::authorize('view', $this->project);
        $run = $this->project->runs()->latest('id')->first();

        $steps = $run?->steps()->where('step_name', 'not like', 'tool:%')->where('step_name', 'not like', 'analysis:paper:%')
            ->orderBy('id')->get(['id', 'agent_name', 'status', 'started_at', 'duration_ms']) ?? collect();

        return view('livewire.agent-monitor', ['run' => $run, 'steps' => $steps, 'agents' => ['planner' => 'Perencana Riset', 'discovery' => 'Penelusuran Literatur', 'analysis' => 'Analisis Dokumen', 'synthesis' => 'Sintesis Literatur', 'research-gap' => 'Kandidat Celah Riset', 'verification' => 'Verifikasi Bukti']]);
    }
}
