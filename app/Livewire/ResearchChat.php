<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Actions\AskResearchQuestion;
use App\Models\ResearchProject;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

class ResearchChat extends Component
{
    public ResearchProject $project;

    public bool $floating = true;

    public bool $open = false;

    public string $question = '';

    public bool $localOnly = false;

    public function mount(ResearchProject $project, bool $floating = true): void
    {
        Gate::authorize('view', $project);
        $this->project = $project;
        $this->floating = $floating;
        $this->localOnly = config('ai.local_tools_only', false);
    }

    public function toggle(): void
    {
        Gate::authorize('view', $this->project);
        $this->open = ! $this->open;
        $this->dispatch($this->open ? 'research-chat-opened' : 'research-chat-closed');
    }

    public function sendQuestion(AskResearchQuestion $ask): void
    {
        Gate::authorize('update', $this->project);
        $input = $this->validate(['question' => ['required', 'string', $this->localOnly ? 'max:500' : 'max:4000']]);
        $ask($this->project, $input['question'], $this->localOnly);
        $this->project->unsetRelation('chatSession');
        $this->reset('question');
        $this->dispatch('research-chat-opened');
    }

    public function render(): View
    {
        Gate::authorize('view', $this->project);
        $messages = collect();
        if ($this->open || ! $this->floating) {
            $this->project->loadMissing([
                'chatSession.messages' => fn ($query) => $query->latest('id')->limit(100),
                'chatSession.messages.toolExecutionLogs' => fn ($query) => $query
                    ->select(['id', 'chat_message_id', 'tool_name', 'status', 'duration_ms'])->orderBy('id'),
            ]);
            $messages = $this->project->chatSession?->messages->reverse() ?? collect();
        }

        return view('livewire.research-chat', [
            'messages' => $messages,
        ]);
    }
}
