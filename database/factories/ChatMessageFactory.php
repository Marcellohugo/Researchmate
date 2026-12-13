<?php

namespace Database\Factories;

use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\ResearchProject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ChatMessage> */
class ChatMessageFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'chat_session_id' => function (array $attributes): int {
                if (! isset($attributes['project_id'])) {
                    return ChatSession::factory()->create()->id;
                }

                $project = ResearchProject::query()->findOrFail((int) value($attributes['project_id']));

                return ChatSession::query()->firstOrCreate(
                    ['project_id' => $project->id],
                    ['user_id' => $project->user_id, 'title' => $project->title],
                )->id;
            },
            'role' => 'assistant',
            'content' => 'Pesan contoh sintetis untuk pengujian relasi.',
            'source_references' => [],
            'status' => 'completed',
        ];
    }
}
