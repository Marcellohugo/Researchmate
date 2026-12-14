<?php

declare(strict_types=1);

namespace App\Actions;

use App\Jobs\AnswerResearchQuestion;
use App\Models\ChatMessage;
use App\Models\ResearchProject;
use App\Services\AI\OfflineToolRouter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class AskResearchQuestion
{
    public function __construct(private readonly OfflineToolRouter $router) {}

    public function __invoke(ResearchProject $project, string $question, bool $localOnly = false): ChatMessage
    {
        $key = 'research-chat:'.$project->user_id;
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['question' => 'Terlalu banyak pertanyaan. Tunggu sebentar sebelum mengirim lagi.']);
        }
        RateLimiter::hit($key, 60);

        // Perintah yang dikenali selalu bisa berjalan tanpa model, bahkan saat worker mati.
        $local = $localOnly || $this->router->supports($question);
        $answer = DB::transaction(function () use ($project, $question, $local): ChatMessage {
            $session = $project->chatSession()->firstOrCreate([], ['user_id' => $project->user_id, 'title' => $project->title]);
            $session->messages()->create(['project_id' => $project->id, 'role' => 'user', 'content' => $question, 'status' => 'completed', 'source_references' => []]);

            $reply = $session->messages()->create(['project_id' => $project->id, 'role' => 'assistant', 'content' => '', 'status' => 'pending', 'source_references' => []]);
            if ($local) {
                $this->executeLocal($project, $question, $reply);
            }

            return $reply;
        });
        if (! $local) {
            AnswerResearchQuestion::dispatch($answer->id, $question)->afterCommit();
        }

        return $answer;
    }

    private function executeLocal(ResearchProject $project, string $question, ChatMessage $reply): void
    {
        $started = now();
        $timer = hrtime(true);
        try {
            $call = $this->router->run($question, $project);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['question' => $e->getMessage()]);
        }

        $sources = [];
        foreach ($call['result']['matches'] ?? [] as $match) {
            $sources[] = [
                'chunk_id' => $match['chunk_id'], 'document_id' => $match['document_id'],
                'paper_id' => $match['paper_id'], 'page_number' => $match['page_number'],
                'original_filename' => $match['filename'],
            ];
        }
        $reply->update([
            'status' => 'completed', 'content' => $this->router->answer($call),
            'source_references' => $sources,
        ]);
        $reply->logs()->create([
            'tool_name' => $call['tool'], 'status' => 'completed',
            'started_at' => $started, 'completed_at' => now(),
            'duration_ms' => (int) round((hrtime(true) - $timer) / 1_000_000),
            'input_summary' => ['mode' => 'local', 'parameters' => array_keys($call['arguments'])],
            'result_summary' => ['source_count' => count($sources), 'paper_count' => $call['result']['count'] ?? null],
        ]);
    }
}
