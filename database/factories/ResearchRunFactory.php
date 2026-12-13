<?php

namespace Database\Factories;

use App\Models\ResearchProject;
use App\Models\ResearchRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ResearchRun> */
class ResearchRunFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['project_id' => ResearchProject::factory()];
    }
}
