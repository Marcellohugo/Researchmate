<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\AI\OfflineToolRouter;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class DemoToolCommand extends Command
{
    protected $signature = 'research:demo-tool {prompt : Perintah normalisasi atau satu DOI}';

    protected $description = 'Jalankan normalisasi DOI secara luring tanpa model AI atau koneksi internet.';

    public function handle(OfflineToolRouter $router): int
    {
        try {
            $trace = $router->normalizeDoi((string) $this->argument('prompt'));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line(json_encode($trace, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG));

        return self::SUCCESS;
    }
}
