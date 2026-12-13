<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ResearchProject;
use App\Services\Academic\OpenAlexFullTextService;
use App\Services\Academic\OpenAlexService;
use App\Services\Academic\PaperIdentity;
use App\Services\Academic\ProjectPaperMetadata;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OpenAlexController extends Controller
{
    public function index(Request $request, OpenAlexService $openalex, OpenAlexFullTextService $fullText, ProjectPaperMetadata $metadata): View
    {
        $input = $request->validate([
            'query' => 'nullable|string|min:2|max:500',
            'project' => 'nullable|integer',
            'year_from' => 'nullable|integer|min:1500|max:'.(now()->year + 1),
            'year_to' => 'nullable|integer|min:1500|max:'.(now()->year + 1).'|gte:year_from',
        ]);
        $projects = $request->user()->projects()->where('research_mode', 'online')->latest('updated_at')->get();
        $selectedProject = null;
        if (! empty($input['project'])) {
            $selectedProject = ResearchProject::query()->findOrFail((int) $input['project']);
            Gate::authorize('view', $selectedProject);
        }
        $records = [];
        $searchError = null;
        if (! empty($input['query'])) {
            try {
                $records = $openalex->search($input['query'], isset($input['year_from']) ? (int) $input['year_from'] : null, isset($input['year_to']) ? (int) $input['year_to'] : null, 20, true);
                $records = $fullText->availableRecords($records);
            } catch (\Throwable) {
                $searchError = 'OpenAlex belum dapat dihubungi. Coba kembali beberapa saat lagi.';
            }
        }

        $targetProject = $projects->firstWhere('id', $request->old('project_id'))
            ?? ($selectedProject?->research_mode === 'online' ? $selectedProject : ($projects->count() === 1 ? $projects->first() : null));
        $matches = [];
        if ($targetProject && $records !== []) {
            $papers = $metadata->forProject($targetProject);
            foreach ($records as $index => $record) {
                $matches[$index] = PaperIdentity::match($papers, $record);
            }
        }

        return view('research.openalex', compact('projects', 'selectedProject', 'targetProject', 'records', 'matches', 'searchError'));
    }

    public function store(Request $request, OpenAlexService $openalex, OpenAlexFullTextService $fullText, ProjectPaperMetadata $metadata): RedirectResponse
    {
        $input = $request->validate(['project_id' => 'required|integer', 'work_id' => ['required', 'string', 'regex:/^W\d+$/'], 'allow_same_title' => 'sometimes|boolean']);
        $project = ResearchProject::query()->findOrFail((int) $input['project_id']);
        Gate::authorize('update', $project);
        if ($project->research_mode !== 'online') {
            throw ValidationException::withMessages(['project_id' => 'Pilih proyek dengan mode penelusuran online.']);
        }
        if ($project->runs()->blocking()->exists()) {
            throw ValidationException::withMessages(['project_id' => 'Tunggu aksi AI selesai sebelum menambahkan sumber.']);
        }
        try {
            $record = $openalex->work($input['work_id']);
            $match = PaperIdentity::match($metadata->forProject($project), $record);
            $allowSameTitle = $request->boolean('allow_same_title');
            if ($match && $match['field'] !== 'title') {
                return to_route('projects.literature.show', [$project, $match['paper']])->with('status', 'Artikel ini sudah ada dalam koleksi. PDF dan analisis sebelumnya tetap tersimpan.');
            }
            if ($match && ! $allowSameTitle) {
                return back()->withInput()->withErrors(['openalex' => 'Judul ini sudah ada di koleksi. Periksa artikel yang tersimpan sebelum menambahkan karya berbeda dengan judul yang sama.']);
            }
            $ids = $openalex->save($project, [$record], allowSameTitle: $allowSameTitle);
            if ($ids === []) {
                throw new \RuntimeException('Koleksi proyek sudah penuh. Pilih proyek lain.');
            }
            $paper = $project->papers()->findOrFail($ids[0]);
            if (! $paper->pdf_url) {
                return to_route('projects.literature.show', [$project, $paper])->with('status', 'Artikel ini sudah ada dalam koleksi.');
            }
            $fullText->enqueue($project, $paper);
        } catch (\Throwable $exception) {
            return back()->withInput()->withErrors(['openalex' => $exception->getMessage()]);
        }

        return to_route('projects.literature.show', [$project, $paper])->with('status', 'PDF akses terbuka sedang diambil dan diindeks. Analisis tersedia setelah teks lengkap siap.');
    }
}
