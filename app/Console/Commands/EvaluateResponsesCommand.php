<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ResearchProject;
use App\Services\AI\ResponseEvaluation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class EvaluateResponsesCommand extends Command
{
    protected $signature = 'ai:evaluate
        {--project= : ID proyek sumber}
        {--user= : ID pemilik proyek}
        {--cases= : Path JSON kasus gold yang telah diperiksa manusia}
        {--repeat=1 : Pengulangan tiap kasus, 1 sampai 10}
        {--report= : Nilai ulang snapshot laporan sebelumnya tanpa memanggil AI}
        {--reviews= : Path JSON daftar review manusia terhadap hash snapshot}
        {--output= : Nama file laporan baru di storage/app/private/evaluations}';

    protected $description = 'Ukur respons chat RAG secara kuantitatif dan kualitatif tanpa menyimpan pesan uji ke percakapan.';

    public function handle(ResponseEvaluation $evaluation): int
    {
        try {
            Validator::make($this->options(), [
                'project' => 'nullable|integer|min:1', 'user' => 'required|integer|min:1',
                'repeat' => 'required|integer|min:1|max:10',
                'output' => ['nullable', 'string', 'max:120', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9_.-]*\.json$/'],
            ])->validate();
            $filename = $this->option('output') ?: now()->format('Ymd-His').'-'.bin2hex(random_bytes(3)).'.json';
            $directory = storage_path('app/private/evaluations');
            $path = $directory.'/'.$filename;
            if (file_exists($path)) {
                throw new RuntimeException('Nama laporan sudah ada. Pilih --output baru; laporan lama tidak ditimpa.');
            }
            if ($this->option('report')) {
                if ($this->option('cases') || $this->option('project')) {
                    throw new RuntimeException('--report tidak dapat digabungkan dengan --cases atau --project.');
                }
                $report = $this->readJson((string) $this->option('report'));
                ResearchProject::query()->whereKey($report['project_id'] ?? 0)->where('user_id', $this->option('user'))->firstOrFail();
                if ((int) ($report['user_id'] ?? 0) !== (int) $this->option('user')) {
                    throw new RuntimeException('Pemilik snapshot tidak sesuai dengan --user.');
                }
                $report = $evaluation->assess($report, $this->option('reviews') ? $this->readJson((string) $this->option('reviews')) : []);
            } else {
                if (! $this->option('project') || ! $this->option('cases') || $this->option('reviews')) {
                    throw new RuntimeException('Gunakan --project, --user dan --cases untuk pengujian baru; --reviews hanya bersama --report.');
                }
                $project = ResearchProject::query()->whereKey($this->option('project'))->where('user_id', $this->option('user'))->firstOrFail();
                $cases = $evaluation->cases($project, $this->readJson((string) $this->option('cases')));
                $this->info('Menjalankan '.count($cases).' kasus × '.$this->option('repeat').'; setiap pesan/log sementara akan di-rollback.');
                $report = $evaluation->run($project, $cases, (int) $this->option('repeat'));
            }
            if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
                throw new RuntimeException('Direktori laporan privat tidak dapat dibuat.');
            }
            $stream = fopen($path, 'x');
            if ($stream === false) {
                throw new RuntimeException('Laporan tidak dapat dibuat atau nama sudah dipakai.');
            }
            try {
                $json = json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                if (fwrite($stream, $json) !== strlen($json)) {
                    throw new RuntimeException('Penulisan laporan tidak lengkap.');
                }
            } finally {
                fclose($stream);
            }
            chmod($path, 0600);
            $this->line('Laporan privat: '.$path);
            foreach ($report['quantitative'] as $name => $metric) {
                $this->line($name.': '.json_encode($metric, JSON_THROW_ON_ERROR));
            }
            $diagnostics = $report['diagnostics'];
            foreach ($diagnostics['by_category'] as $category => $counts) {
                $this->line('Status bukti sesuai acuan · '.$category.' · '.$counts['correct_status'].'/'.$counts['count']);
            }
            if ($diagnostics['repeated_cases'] > 0) {
                $this->line('Status dan artikel yang dikutip konsisten pada '.$diagnostics['stable_status_and_papers'].' dari '.$diagnostics['repeated_cases'].' pertanyaan berulang.');
            }
            $this->line('Review manusia: '.$report['qualitative']['fully_reviewed_samples'].'/'.$report['sample_count'].' sampel, minimal 2 reviewer per sampel.');
            $this->info('Status: '.$report['overall_status'].' (validitas sumber bukan jaminan kebenaran ilmiah).');

            return match ($report['overall_status']) {
                'passed' => self::SUCCESS, 'failed' => self::FAILURE, default => self::INVALID,
            };
        } catch (ValidationException $exception) {
            $this->error(implode(' ', $exception->validator->errors()->all()));
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());
        }

        return self::FAILURE;
    }

    /** @return array<mixed> */
    private function readJson(string $path): array
    {
        if (! is_file($path) || ! is_readable($path) || filesize($path) > 20 * 1024 * 1024) {
            throw new RuntimeException('Berkas JSON harus tersedia, terbaca, dan maksimal 20 MB.');
        }
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($data)) {
            throw new RuntimeException('Isi berkas harus berupa objek/daftar JSON.');
        }

        return $data;
    }
}
