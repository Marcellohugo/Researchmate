<?php

namespace Database\Factories;

use App\Models\AgentStep;
use App\Models\ChatMessage;
use App\Models\ToolExecutionLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ToolExecutionLog> */
class ToolExecutionLogFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'loggable_type' => fn (array $attributes) => isset($attributes['agent_step_id']) ? AgentStep::class : ChatMessage::class,
            'loggable_id' => fn (array $attributes) => value($attributes['chat_message_id'] ?? $attributes['agent_step_id'] ?? ChatMessage::factory()),
            'tool_name' => 'synthetic_fixture',
            'status' => 'completed',
            'duration_ms' => 12,
            'input_summary' => ['synthetic' => true],
            'result_summary' => ['count' => 1],
            'started_at' => now()->subMilliseconds(12),
            'completed_at' => now(),
        ];
    }
}
