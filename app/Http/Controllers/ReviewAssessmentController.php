<?php

namespace App\Http\Controllers;

use App\Models\DraftAssessment;
use App\Models\ResearchProject;
use App\Models\ResearchRun;
use App\Services\Reports\DraftEvaluation;
use App\Services\Reports\DraftEvidence;
use App\Services\Reports\ReportDocumentRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReviewAssessmentController extends Controller
{
    public function show(ResearchProject $project, ResearchRun $run): View
    {
        Gate::authorize('view', $project);
        $evaluation = new DraftEvaluation($run);

        return view('research.review-assessment', compact('project', 'run', 'evaluation'));
    }

    public function download(ResearchProject $project, ResearchRun $run, string $format, ReportDocumentRenderer $renderer): Response
    {
        Gate::authorize('view', $project);
        $mime = match ($format) {
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'pdf' => 'application/pdf',
            default => abort(404),
        };
        $report = (new DraftEvaluation($run))->report();

        return response($renderer->render($report, $format), 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="evaluasi-draf-'.$project->id.'-'.$run->id.'.'.$format.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function store(ResearchProject $project, ResearchRun $run, Request $request): RedirectResponse
    {
        Gate::authorize('update', $project);
        $report = DraftEvidence::report($run);
        $claims = DraftAssessment::where('run_id', $run->id)->oldest('id')->first()->claims ?? DraftEvidence::claims($report);
        abort_if($claims === [], 422);
        $keys = array_keys($claims);
        $data = $request->validate([
            'reviewer' => ['required', 'string', 'max:80'],
            'ratings' => ['required', 'array:'.implode(',', $keys), 'required_array_keys:'.implode(',', $keys)],
            'ratings.*' => ['required', 'array:grade,note'],
            'ratings.*.grade' => ['required', Rule::in(array_keys(DraftEvidence::GRADES))],
            'ratings.*.note' => ['nullable', 'required_if:ratings.*.grade,partial,none', 'string', 'max:1000'],
            'qualitative' => ['sometimes', 'array:'.implode(',', array_keys(DraftEvaluation::QUESTIONS))],
            'qualitative.*' => ['nullable', 'string', 'max:1000'],
        ], ['ratings.*.note.required_if' => 'Jelaskan bagian klaim yang kurang mendapat dukungan.', 'ratings.*.grade.required' => 'Pilih tingkat dukungan untuk setiap klaim.']);
        $reviewer = Str::squish($data['reviewer']);
        $reviewerKey = Str::lower($reviewer);
        DB::transaction(function () use ($run, $data, $reviewer, $reviewerKey, $claims): void {
            ResearchRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            $existing = DraftAssessment::where('run_id', $run->id)->pluck('reviewer_key');
            if ($existing->containsStrict($reviewerKey) || $existing->count() >= 2) {
                throw ValidationException::withMessages(['reviewer' => 'Penilaian ini sudah tersimpan. Setiap draf menerima satu isian dari masing-masing dua penilai berbeda.']);
            }
            DraftAssessment::create([
                'run_id' => $run->id, 'reviewer' => $reviewer, 'reviewer_key' => $reviewerKey,
                'claims' => $claims, 'ratings' => $data['ratings'],
                'qualitative' => array_filter($data['qualitative'] ?? [], filled(...)) ?: null,
            ]);
        });

        return to_route('projects.reviews.assessments', [$project, $run])->with('status', 'Penilaian tersimpan.');
    }
}
