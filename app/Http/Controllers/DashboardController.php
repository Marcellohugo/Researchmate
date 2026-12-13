<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ResearchProject;
use App\Models\ResearchRun;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Menampilkan pencarian proyek milik akun yang sedang masuk. */
class DashboardController extends Controller
{
    /** Menampilkan proyek pengguna dengan pencarian serta paginasi. */
    public function __invoke(Request $request): View
    {
        // Ambil identitas akun dari sesi autentikasi permintaan.
        $user = $request->user();
        // Hentikan permintaan bila tidak ada model pengguna yang sah.
        abort_unless($user instanceof User, 401);
        Gate::authorize('viewAny', ResearchProject::class);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:200']]);
        $search = $filters['search'] ?? '';
        // Batasi pencarian pada proyek milik pengguna ini.
        $owned = ResearchProject::query()->where('user_id', $user->id);

        return view('dashboard', [
            'projects' => $owned->withCount(['documents', 'papers'])
                ->addSelect(['latest_review_id' => ResearchRun::query()->select('id')
                    ->whereColumn('project_id', 'research_projects.id')->where('status', 'completed')
                    ->where('workflow_state->action', 'reviewing')->latest('id')->limit(1)])
                ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->whereLike('title', '%'.$search.'%')->orWhereLike('research_question', '%'.$search.'%')))
                ->latest('updated_at')->latest('id')->paginate(12)->withQueryString(),
        ]);
    }
}
