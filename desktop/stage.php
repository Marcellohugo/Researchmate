<?php

declare(strict_types=1);

// Buat paket dari daftar sumber aplikasi. Basis data, .env, dan penyimpanan web tidak disalin.
$root = dirname(__DIR__);
$stage = getcwd();
if ($stage === $root || ! is_file($stage.'/vendor/nativephp/desktop/composer.json') || is_file($stage.'/.env.docker')) {
    throw new RuntimeException('Jalankan hanya dalam direktori khusus build desktop.');
}
$copy = static function (string $src, string $dest): void {
    if (! is_dir(dirname($dest))) {
        mkdir(dirname($dest), 0755, true);
    }
    if (! copy($src, $dest)) {
        throw new RuntimeException('Gagal menyalin '.$src);
    }
};
foreach (['app', 'config', 'database/migrations', 'lang', 'resources/views', 'resources/prompts', 'routes', 'public/build'] as $dir) {
    if (! is_dir($root.'/'.$dir)) {
        throw new RuntimeException('Direktori belum tersedia: '.$dir);
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->isLink() || ! $file->isFile() || ! in_array($file->getExtension(), ['php', 'js', 'css', 'json', 'md', 'woff2'], true)) {
            continue;
        }
        $copy($file->getPathname(), $stage.substr($file->getPathname(), strlen($root)));
    }
}
foreach (['artisan', 'bootstrap/app.php', 'bootstrap/providers.php', 'public/index.php', 'public/favicon.ico', 'public/favicon.svg', 'public/apple-touch-icon.png'] as $file) {
    $copy($root.'/'.$file, $stage.'/'.$file);
}
foreach (['bootstrap/cache', 'storage/app/private', 'storage/logs', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views'] as $dir) {
    if (! is_dir($stage.'/'.$dir)) {
        mkdir($stage.'/'.$dir, 0755, true);
    }
}
$copy(__DIR__.'/NativeAppServiceProvider.php', $stage.'/app/Providers/NativeAppServiceProvider.php');
$copy(__DIR__.'/nativephp.php', $stage.'/config/nativephp.php');
// PHP NativePHP Windows menyertakan DOM, tetapi dapat tidak memuat ext-xmlwriter.
// Autoload hanya dipanggil bila kelas bawaan belum tersedia.
$copy(__DIR__.'/WordXmlWriter.php', $stage.'/bootstrap/WordXmlWriter.php');
$composer = json_decode(file_get_contents($stage.'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
$composer['autoload']['classmap'] = array_values(array_unique([
    ...($composer['autoload']['classmap'] ?? []),
    'bootstrap/WordXmlWriter.php',
]));
file_put_contents($stage.'/composer.json', json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
$template = file_get_contents(__DIR__.'/desktop.env.example');
file_put_contents($stage.'/.env', str_replace('APP_KEY=', 'APP_KEY=base64:'.base64_encode(random_bytes(32)), $template));
