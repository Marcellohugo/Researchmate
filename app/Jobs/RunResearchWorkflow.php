<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ResearchRun;
use App\Services\AI\AgentOrchestrator;
use App\Services\AI\IndependentResearchActions;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Pekerjaan antrean yang menjalankan satu giliran orkestrasi berdasarkan ID run. */
class RunResearchWorkflow implements ShouldQueue
{
    use Queueable;

    // Batas jumlah percobaan job sebelum dinyatakan gagal.
    public int $tries = 3;

    // Batas durasi satu eksekusi worker, dalam detik.
    public int $timeout = 1800;

    // Simpan hanya ID run agar keadaan terbaru dibaca saat worker berjalan.
    public function __construct(public int $runId) {}

    /** @return list<int> */
    // Beri layanan lokal waktu pulih sebelum percobaan berikutnya.
    public function backoff(): array
    {
        return [60, 120];
    }

    // Muat run yang masih ada dan delegasikan penguncian serta transisi tahap ke orchestrator.
    public function handle(AgentOrchestrator $orchestrator): void
    {
        $run = ResearchRun::query()->find($this->runId);
        if ($run !== null) {
            $orchestrator->run($run);
        }
    }

    public function failed(?\Throwable $exception): void
    {
        $run = ResearchRun::query()->find($this->runId);
        if ($run !== null) {
            IndependentResearchActions::fail($run, $exception);
        }
    }
}
