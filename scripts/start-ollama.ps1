# Mulai server dan model Qwen di Docker; tidak menjalankan Ollama pada Windows.
param([string]$EnvFile)

$ErrorActionPreference = 'Stop'
$taskRoot = Split-Path -Parent $PSScriptRoot
$null = Get-Command docker -ErrorAction Stop
if (-not $EnvFile) { $EnvFile = if (Test-Path -LiteralPath (Join-Path $taskRoot '.env.docker')) { '.env.docker' } else { '.env' } }
$taskEnvFile = if ([IO.Path]::IsPathRooted($EnvFile)) { $EnvFile } else { Join-Path $taskRoot $EnvFile }
if (-not (Test-Path -LiteralPath $taskEnvFile)) { throw 'Konfigurasi belum tersedia. Salin .env.example ke .env dan isi kunci aplikasi/database/Qdrant.' }
$taskPreviousEnvFile = $env:APP_ENV_FILE
$env:APP_ENV_FILE = $taskEnvFile
Push-Location -LiteralPath $taskRoot
try {
    & docker compose --env-file $taskEnvFile up -d --wait ollama
    if ($LASTEXITCODE -ne 0) { throw 'Container Ollama belum siap. Periksa docker compose logs ollama.' }
    # Bootstrap hanya mengunduh model yang belum tersimpan pada volume Docker.
    & docker compose --env-file $taskEnvFile run --rm ollama-models
    if ($LASTEXITCODE -ne 0) { throw 'Persiapan model Qwen gagal. Periksa koneksi unduhan dan log ollama-models.' }
    Write-Output 'Qwen lokal siap di jaringan internal Docker.'
} finally {
    $env:APP_ENV_FILE = $taskPreviousEnvFile
    Pop-Location
}
