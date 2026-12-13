<?php

declare(strict_types=1);

use App\Http\Controllers\ResearchChatController;
use App\Models\ChatMessage;
use App\Models\ResearchProject;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing')) {
    throw new RuntimeException('Verifikasi ini hanya boleh berjalan di lingkungan testing.');
}

DB::beginTransaction();
try {
    $project = ResearchProject::factory()->create();
    Auth::login($project->user);
    $session = $project->chatSession()->create(['user_id' => $project->user_id, 'title' => $project->title]);
    $report = [];
    for ($number = 1; $number <= 50; $number++) {
        $message = $session->messages()->create(['role' => 'assistant', 'content' => 'Pesan uji relasi '.$number, 'status' => 'completed']);
        $message->logs()->create(['tool_name' => 'verification_fixture', 'status' => 'completed', 'duration_ms' => 1]);
        if (! in_array($number, [1, 50], true)) {
            continue;
        }
        $fresh = $project->fresh();
        DB::enableQueryLog();
        DB::flushQueryLog();
        app(ResearchChatController::class)->index($fresh);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $report[] = ['message_count' => $number, 'log_count' => $number, 'query_count' => count($queries), 'queries' => array_column($queries, 'query')];
        if (count($queries) !== 3 || $fresh->chatSession->messages->count() !== $number
            || $fresh->chatSession->messages->contains(fn (ChatMessage $item): bool => ! $item->relationLoaded('toolExecutionLogs'))) {
            throw new RuntimeException('Riwayat belum memenuhi kontrak tiga query dengan eager loading.');
        }
    }
    echo json_encode(['scenario' => 'Controller riwayat ResearchMate, tanpa autentikasi/routing/render', 'results' => $report], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    DB::rollBack();
}
