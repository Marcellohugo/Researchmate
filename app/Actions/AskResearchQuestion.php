<?php

declare(strict_types=1);

namespace App\Actions;

use App\Jobs\AnswerResearchQuestion;
use App\Models\ChatMessage;
use App\Models\ResearchProject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AskResearchQuestion
{
    public function __invoke(ResearchProject $project, string $question): void
    {
        $key = 'research-chat:'.$project->user_id;
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['question' => 'Terlalu banyak pertanyaan. Tunggu sebentar sebelum mengirim lagi.']);
        }
        RateLimiter::hit($key, 60);

        $answer = DB::transaction(function () use ($project, $question): ChatMessage {
            $session = $project->chatSession()->firstOrCreate([], ['user_id' => $project->user_id, 'title' => $project->title]);
            $session->messages()->create(['project_id' => $project->id, 'role' => 'user', 'content' => $question, 'status' => 'completed', 'source_references' => []]);

            return $session->messages()->create(['project_id' => $project->id, 'role' => 'assistant', 'content' => '', 'status' => 'pending', 'source_references' => []]);
        });
        AnswerResearchQuestion::dispatch($answer->id, $question)->afterCommit();
    }
}
