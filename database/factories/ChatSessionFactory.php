<?php

namespace Database\Factories;

use App\Models\ChatSession;
use App\Models\ResearchProject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ChatSession> */
class ChatSessionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'project_id' => fn (array $attributes) => ResearchProject::factory()->create(
                isset($attributes['user_id']) ? ['user_id' => value($attributes['user_id'])] : [],
            )->id,
            'title' => 'Percakapan contoh sintetis',
        ];
    }
}
