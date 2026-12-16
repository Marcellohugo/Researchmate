<?php

declare(strict_types=1);

use App\Http\Controllers\ResearchProjectController;
use App\Http\Requests\ProjectRequest;
use App\Models\ToolExecutionLog;
use App\Models\User;
use App\Services\AI\OllamaService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

// Jalankan di proses CLI sendiri. Seluruh data uji hilang saat koneksi ditutup.
require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.example');
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $error): never {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
});
Http::preventStrayRequests();
config([
    'app.key' => 'base64:'.base64_encode(random_bytes(32)),
    'database.default' => 'sqlite',
    'database.connections.sqlite.database' => ':memory:',
    'cache.default' => 'array',
    'queue.default' => 'sync',
    'session.driver' => 'array',
]);
DB::purge('sqlite');
if (DB::getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
    throw new RuntimeException('Pengujian ini hanya boleh memakai SQLite dalam memori.');
}
if (Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}

$user = User::create(['name' => 'Uji lokal', 'email' => 'desktop@example.test', 'password' => bin2hex(random_bytes(16))]);
$request = ProjectRequest::create('/projects', 'POST', [
    'title' => 'Riset lokal', 'topic' => 'Pendidikan', 'research_question' => 'Apa metodenya?',
    'language' => 'id', 'target_papers' => 3,
]);
$request->setUserResolver(fn () => $user);
$request->setContainer($app);
$request->validateResolved();
$redirect = $app->make(ResearchProjectController::class)->store($request);
$project = $user->projects()->sole();
if (! $project->history()->where('payload->title', 'Riset lokal')->exists()
    || ! $redirect->isRedirect(route('projects.show', $project))) {
    throw new RuntimeException('Riwayat atau pengalihan proyek gagal.');
}
$message = $project->messages()->create(['role' => 'user', 'content' => $project->research_question]);
$log = $message->logs()->create(['tool_name' => 'normalize_doi', 'result_summary' => ['doi' => '10.1234/uji']]);
if ($project->chatSession?->user_id !== $user->id
    || ! $message->logs()->where('result_summary->doi', '10.1234/uji')->exists()) {
    throw new RuntimeException('Relasi sesi atau pencarian JSON gagal.');
}
$project->delete();
if (ToolExecutionLog::find($log->id) !== null) {
    throw new RuntimeException('Penghapusan berantai log gagal.');
}

echo "SQLite OK (migrasi, proyek, riwayat, sesi, pesan, JSON dan penghapusan berantai).\n";

// Simulasi gateway dengan kunci fiktif, tanpa permintaan ke layanan pengguna.
config([
    'ai.chat_provider' => 'senopati',
    'ai.chat_model' => 'qwen3:14b',
    'ai.senopati_key' => 'uji-desktop',
]);
Http::fake(['https://senopati.lab-alpro.com/llm-gateway/v1/chat/completions' => Http::sequence()
    ->pushFailedConnection('detail-internal')
    ->push(['error' => 'detail-internal'], 401),
]);
foreach (['koneksi internet', 'kunci dan izin akses'] as $hint) {
    try {
        $app->make(OllamaService::class)->chat([['role' => 'user', 'content' => 'Uji']]);
    } catch (RuntimeException $exception) {
        if (str_contains($exception->getMessage(), $hint) && ! str_contains($exception->getMessage(), 'detail-internal')) {
            continue;
        }
    }
    throw new RuntimeException('Petunjuk pemulihan desktop tidak sesuai untuk '.$hint);
}
echo "Senopati OK (simulasi layanan mati dan kunci ditolak).\n";
