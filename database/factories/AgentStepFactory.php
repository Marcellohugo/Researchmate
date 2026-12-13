<?php

namespace Database\Factories;

use App\Models\AgentStep;
use App\Models\ResearchRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AgentStep> */
class AgentStepFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'run_id' => ResearchRun::factory(),
            'agent_name' => 'synthetic_fixture',
            'step_name' => 'synthetic_fixture',
        ];
    }
}
