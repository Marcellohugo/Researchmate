<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\ResearchProject;
use App\Models\ResearchRun;

/** Membawa referensi proyek, run, dan input agen dalam wadah readonly selama satu tahap eksekusi. */
final readonly class AgentContext
{
    /**
     * Mengikat proyek, run aktif, dan input tahap tanpa mengizinkan penggantian properti konteks.
     *
     * @param  array<string, mixed>  $input
     */
    public function __construct(public ResearchProject $project, public ResearchRun $run, public array $input = []) {}
}
