# Build terisolasi Windows x64. Tidak menyalin .env, vendor, storage, atau data akun dari aplikasi web.
[CmdletBinding()]
param()
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$stage = Join-Path ([IO.Path]::GetTempPath()) ('rm-build-' + [guid]::NewGuid().ToString('N').Substring(0, 10))
$destination = Join-Path $root 'output\Desktop'
if ($env:OS -ne 'Windows_NT') { throw 'Gunakan Windows 10/11 x64.' }
foreach ($tool in @('php','composer','node','npm.cmd')) { $null = Get-Command $tool -ErrorAction Stop }
try {
    Push-Location -LiteralPath $root
    if (-not (Test-Path -LiteralPath 'vendor/autoload.php')) { throw 'Jalankan composer install terlebih dahulu.' }
    & npm.cmd ci --no-audit --no-fund
    if ($LASTEXITCODE) { throw 'Instalasi dependensi frontend gagal.' }
    & npm.cmd run build
    if ($LASTEXITCODE) { throw 'Build frontend gagal.' }
    New-Item -ItemType Directory -Path $stage | Out-Null
    Write-Output "Direktori build terpisah: $stage"
    Copy-Item -LiteralPath 'composer.json','composer.lock' -Destination $stage
    Set-Location -LiteralPath $stage
    & composer require nativephp/desktop:2.6.0 --update-no-dev --prefer-dist --no-scripts --no-interaction --no-progress
    if ($LASTEXITCODE) { throw 'Instalasi NativePHP gagal.' }
    & php (Join-Path $root 'desktop\stage.php')
    if ($LASTEXITCODE) { throw 'Penyiapan sumber desktop gagal.' }
    & composer dump-autoload --optimize --no-dev --no-interaction
    if ($LASTEXITCODE) { throw 'Penyiapan autoload gagal.' }
    & php artisan native:build win x64 --no-interaction
    $version = (Select-String -LiteralPath (Join-Path $root 'desktop\desktop.env.example') -Pattern '^NATIVEPHP_APP_VERSION=([\d.]+)$').Matches.Groups[1].Value
    $installer = Join-Path $stage "nativephp\electron\dist\ResearchMate-$version-setup.exe"
    if ($LASTEXITCODE -or -not (Test-Path -LiteralPath $installer -PathType Leaf) -or (Get-Item -LiteralPath $installer).Length -lt 1MB) {
        throw 'Installer Windows tidak dihasilkan. Periksa log native:build.'
    }
    $runtime = Join-Path $stage 'nativephp\electron\dist\win-unpacked\resources\build'
    & (Join-Path $runtime 'php\php.exe') -n -d 'error_reporting=E_ALL & ~E_DEPRECATED' (Join-Path $root 'scripts\tests\desktop-export.php') (Join-Path $runtime 'app')
    if ($LASTEXITCODE) { throw 'Uji ekspor Windows gagal. Installer tidak disalin.' }
    New-Item -ItemType Directory -Path $destination -Force | Out-Null
    Copy-Item -LiteralPath $installer -Destination $destination
    $hash = Get-FileHash -LiteralPath $installer -Algorithm SHA256
    $hash.Hash + '  ' + (Split-Path -Leaf $installer) | Set-Content -LiteralPath (Join-Path $destination 'SHA256.txt') -Encoding Ascii
    $hash | Format-List
    Write-Output "Installer siap di $destination"
} finally {
    Pop-Location
}
