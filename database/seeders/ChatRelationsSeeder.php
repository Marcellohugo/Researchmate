<?php

namespace Database\Seeders;

use App\Models\AgentStep;
use App\Models\ChatMessage;
use App\Models\ToolExecutionLog;
use Illuminate\Database\Seeder;

/** Fixture sintetis opt-in; tidak dipanggil oleh DatabaseSeeder atau mengubah proyek yang sudah ada. */
class ChatRelationsSeeder extends Seeder
{
    public function run(): void
    {
        $message = ChatMessage::factory()->create();
        ToolExecutionLog::factory()->for($message, 'loggable')->create();
        $step = AgentStep::factory()->create([
            'run_id' => $message->project->runs()->create()->id,
        ]);
        ToolExecutionLog::factory()->for($step, 'loggable')->create();
    }
}
