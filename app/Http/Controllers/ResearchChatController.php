<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\AskResearchQuestion;
use App\Models\ResearchProject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Mengelola riwayat tanya jawab proyek dan mengantrekan jawaban berbasis bukti dokumen. */
class ResearchChatController extends Controller
{
    // Halaman mandiri memakai komponen percakapan yang sama dengan panel melayang.
    public function index(ResearchProject $project): View
    {
        Gate::authorize('view', $project);
        $session = $project->chatSession()->with([
            'messages' => fn ($query) => $query->latest('id')->limit(100),
            'messages.toolExecutionLogs' => fn ($query) => $query
                ->select(['id', 'chat_message_id', 'tool_name', 'status', 'duration_ms'])->orderBy('id'),
        ])->first();
        $project->setRelation('chatSession', $session);

        return view('chat.index', ['project' => $project]);
    }

    // Simpan pertanyaan dan placeholder jawaban dalam transaksi sebelum dispatch job jawaban.
    public function store(Request $request, ResearchProject $project, AskResearchQuestion $ask): RedirectResponse
    {
        Gate::authorize('update', $project);
        $input = $request->validate(['question' => ['required', 'string', 'max:4000']]);
        $ask($project, $input['question']);

        return to_route('projects.chat.index', $project)->with('status', 'Pertanyaan masuk antrean. Jawaban akan menyertakan sumber dari PDF proyek.');
    }
}
