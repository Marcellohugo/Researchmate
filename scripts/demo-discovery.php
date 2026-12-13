<?php

declare(strict_types=1);

use App\Agents\DiscoveryAgent;
use App\Models\AgentStep;
use App\Models\ResearchProject;
use App\Models\ResearchRun;
use App\Models\ToolExecutionLog;
use App\Services\AI\AgentContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\RequestInterface;

// Demo CLI lokal. Jalankan dari berkas atau kirim melalui stdin ke PHP di kontainer app.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = is_file(__DIR__.'/vendor/autoload.php') ? __DIR__ : dirname(__DIR__);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$options = ['options' => ['min_range' => 1]];
$projectId = filter_var(getenv('DEMO_PROJECT_ID'), FILTER_VALIDATE_INT, $options);
$userId = filter_var(getenv('DEMO_USER_ID'), FILTER_VALIDATE_INT, $options);
if (! $projectId || ! $userId) {
    echo "Isi DEMO_PROJECT_ID dan DEMO_USER_ID dengan ID proyek serta pemiliknya.\n";
    exit(1);
}
$project = ResearchProject::query()->whereKey($projectId)->where('user_id', $userId)->first();
if (! $project || ! $project->documents()->where('extraction_status', 'indexed')->exists()) {
    echo "Periksa kepemilikan proyek dan ketersediaan PDF yang sudah diindeks.\n";
    exit(1);
}

// ToolRegistry menyegarkan model sebelum eksekusi. Pertahankan mode luring pada
// setiap pembacaan di proses CLI ini tanpa menulis pengaturan proyek.
$offline = static function (ResearchProject $model): void {
    $model->research_mode = 'offline';
};
$offline($project);
ResearchProject::retrieved($offline);
Http::globalOptions(['allow_redirects' => false, 'proxy' => '']);
Http::globalRequestMiddleware(static function (RequestInterface $request): RequestInterface {
    $url = (string) $request->getUri();
    if ($request->getMethod() !== 'POST' || ! preg_match('~^http://(?:(?:ollama|127\.0\.0\.1|localhost):11434/v1/(?:chat/completions|embeddings)|(?:qdrant|127\.0\.0\.1|localhost):6333/collections/[\w.-]+/points/query)$~D', $url)) {
        throw new RuntimeException('Tujuan jaringan di luar demo lokal.');
    }

    return $request;
});

// Jangan tampilkan abstrak, kredensial, DOI, atau isi mentah respons model.
$safe = static function (string $value): string {
    if (preg_match('/@|https?:|(?:token|password|secret|api[_ -]?key)\b|[a-z0-9_-]{24,}|\d{7,}/iu', $value)) {
        return '[teks disembunyikan]';
    }

    return mb_substr(preg_replace('/[\pC\s]+/u', ' ', $value) ?? '', 0, 180);
};
$plan = $project->runs()->where('status', 'completed')->whereNotNull('research_plan')->latest('id')->first()?->research_plan;
$run = null;
$stepIds = [];
$exit = 1;
$started = hrtime(true);
DB::beginTransaction();
try {
    $run = $project->runs()->create(['status' => 'discovering', 'current_stage' => 'discovering', 'started_at' => now()]);
    $context = new AgentContext($project, $run, ['research_plan' => $plan ?? ['keywords' => $project->keywords]]);
    echo '1. Pertanyaan proyek: '.$safe($project->research_question).PHP_EOL;
    echo "2. DiscoveryAgent meminta keputusan LLM lokal. Alat tersedia: search_project_documents, normalize_doi.\n";
    $result = app(DiscoveryAgent::class)->execute($context);
    $exit = 0;
} catch (Throwable $error) {
    if (str_starts_with($error->getMessage(), 'Model tidak meminta alat penelusuran')) {
        echo "Model tidak meminta alat pencarian. Buka koleksi proyek untuk menunjukkan pencarian manual. Tidak ada pemanggilan pengganti.\n";
        $exit = 2;
    } else {
        echo 'Demo gagal ('.class_basename($error)."). Periksa model lokal, indeks, dan validitas jawaban.\n";
    }
} finally {
    try {
        if ($run) {
            $steps = $run->steps()->with('toolExecutionLogs')->orderBy('id')->get();
            $stepIds = $steps->modelKeys();
            $count = 0;
            foreach ($steps as $step) {
                foreach ($step->toolExecutionLogs as $log) {
                    $count++;
                    echo "3. tool_calls #{$count} → {$log->tool_name} (langkah {$step->id}, log {$log->id})\n";
                    if (isset($step->input_payload['query'])) {
                        echo '   query = '.$safe($step->input_payload['query']).PHP_EOL;
                    }
                    echo "   {$log->status} · {$log->duration_ms} ms";
                    if (isset($step->output_payload['papers'])) {
                        echo ' · '.count($step->output_payload['papers']).' artikel';
                    }
                    echo PHP_EOL;
                }
            }
            echo "   Total: {$steps->count()} langkah, {$count} log alat.\n";
            if (isset($result)) {
                echo '4. ID artikel hasil LLM setelah validasi: '.json_encode($result->output['discovered_paper_ids']).PHP_EOL;
            }
        }
    } finally {
        DB::rollBack();
    }
}
if ($run && (ResearchRun::query()->whereKey($run->id)->exists()
    || AgentStep::query()->where('run_id', $run->id)->exists()
    || ToolExecutionLog::query()->whereIn('agent_step_id', $stepIds)->exists())) {
    echo "Verifikasi rollback gagal. Periksa basis data sebelum mengulang demo.\n";
    exit(1);
}
printf("Rollback terverifikasi. Tidak ada run, langkah, atau log demo tersisa. Durasi %.1f detik.\n", (hrtime(true) - $started) / 1e9);
exit($exit);
