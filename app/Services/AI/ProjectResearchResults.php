<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\PaperAnalysis;
use App\Models\ResearchGap;
use App\Models\ResearchProject;
use App\Models\ResearchRun;
use Illuminate\Support\Collection;

/** Membaca hasil tindakan mandiri tanpa mengganti hasil berhasil dengan pekerjaan yang belum selesai. */
class ProjectResearchResults
{
    /** @return array{analysesByPaper: Collection<int, PaperAnalysis>, gaps: Collection<int, ResearchGap>, latestActions: Collection<string, ResearchRun>, actionRuns: Collection<string, ResearchRun>, pendingCount: int} */
    public function forProject(ResearchProject $project): array
    {
        $runs = $project->runs()->latest('id')->get();
        $legacy = $runs->first(fn (ResearchRun $run): bool => data_get($run->workflow_state, 'execution_mode') !== 'independent');
        $independent = $runs->filter(fn (ResearchRun $run): bool => data_get($run->workflow_state, 'execution_mode') === 'independent' && $run->id > ($legacy->id ?? 0));
        $completed = $independent->where('status', 'completed');
        $latestActions = $completed->unique(fn (ResearchRun $run): mixed => data_get($run->workflow_state, 'action'))
            ->keyBy(fn (ResearchRun $run): string => (string) data_get($run->workflow_state, 'action'));
        $ownedIds = $project->papers()->pluck('papers.id')->all();
        $actionRuns = collect();
        foreach ($independent as $run) {
            $action = (string) data_get($run->workflow_state, 'action');
            $paperIds = data_get($run->workflow_state, 'paper_ids', []);
            $paperIds = $action === 'analyzing' && is_array($paperIds) ? array_intersect($ownedIds, $paperIds) : [];
            foreach ($paperIds ?: [0] as $paperId) {
                $key = $action.':'.$paperId;
                if (! $actionRuns->has($key)) {
                    $actionRuns->put($key, $run);
                }
            }
        }
        $analysisIds = $completed->filter(fn (ResearchRun $run): bool => data_get($run->workflow_state, 'action') === 'analyzing')->modelKeys();
        if ($legacy !== null) {
            $analysisIds[] = $legacy->id;
        }
        $analysesByPaper = $project->analyses()->whereIn('paper_id', $ownedIds)->whereIn('run_id', $analysisIds)
            ->latest('run_id')->latest('id')->get()->unique('paper_id')->keyBy('paper_id');
        $analysesByPaper = ArticleGrounding::forProject($project, $analysesByPaper);
        $gapRun = $latestActions->get('identifying_gaps') ?? $legacy;
        $gaps = $project->gaps()->where('run_id', $gapRun?->id)->whereNotNull('run_id')->latest('id')->get();

        $pendingCount = count($ownedIds) - $analysesByPaper->count();

        return compact('analysesByPaper', 'gaps', 'latestActions', 'actionRuns', 'pendingCount');
    }
}
