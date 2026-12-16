<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use RuntimeException;

/** Basis pengujian Laravel dengan perlindungan database khusus dan konfigurasi AI lokal. */
abstract class TestCase extends BaseTestCase
{
    protected const USES_LIVE_OLLAMA = false;

    // Bangun Laravel; tolak koneksi selain PostgreSQL khusus _test/_testing dengan DB_URL kosong sebelum migrasi test.
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $connection = (string) config('database.default');
        $database = (string) config('database.connections.'.$connection.'.database');
        // Gagal lebih awal sebelum RefreshDatabase dapat menghapus data pada database pengguna.
        if ($connection !== 'pgsql' || preg_match('/_(test|testing)$/', $database) !== 1
            || config('database.connections.'.$connection.'.url')) {
            throw new RuntimeException('Test hanya boleh memakai PostgreSQL dengan nama database berakhiran _test atau _testing dan DB_URL kosong.');
        }

        return $app;
    }

    // Siapkan ulang aplikasi dan fake/prasyarat fitur untuk setiap test setelah setup induk.
    protected function setUp(): void
    {
        parent::setUp();
        // Hanya tes integrasi yang boleh memakai alamat model dari lingkungan.
        if (! static::USES_LIVE_OLLAMA || getenv('RUN_OLLAMA_TESTS') !== '1') {
            config([
                'ai.chat_provider' => 'ollama',
                'ai.senopati_key' => null,
                'ai.ollama_url' => 'http://127.0.0.1:11434',
                'ai.chat_model' => 'qwen3.5:2b',
                'ai.embed_model' => 'qwen3-embedding:0.6b',
            ]);
        }
    }

    // Lewati skenario jika fitur Fortify yang dibutuhkan tidak diaktifkan.
    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
