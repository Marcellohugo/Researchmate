# Satu pintu untuk menjalankan seluruh layanan tanpa PHP, Node, atau Ollama pada Windows.
param(
    [Parameter(Position = 0)][ValidateSet('start', 'stop', 'status', 'logs')][string]$Action = 'start',
    [switch]$Build,
    [ValidateRange(1, 65535)][int]$Port,
    [string]$EnvFile
)

$ErrorActionPreference = 'Stop'
$taskRoot = Split-Path -Parent $PSScriptRoot
$null = Get-Command docker -ErrorAction Stop
if ($Build -and $Action -ne 'start') { throw '-Build hanya digunakan bersama start.' }
if ($PSBoundParameters.ContainsKey('Port') -and $Action -ne 'start') { throw '-Port hanya digunakan bersama start.' }
if (-not $EnvFile) { $EnvFile = if (Test-Path -LiteralPath (Join-Path $taskRoot '.env.docker')) { '.env.docker' } else { '.env' } }
$taskEnvFile = if ([IO.Path]::IsPathRooted($EnvFile)) { $EnvFile } else { Join-Path $taskRoot $EnvFile }
if (-not (Test-Path -LiteralPath $taskEnvFile -PathType Leaf)) { throw 'Konfigurasi belum tersedia. Salin .env.example ke .env dan isi kunci aplikasi/database/Qdrant.' }
$taskPreviousEnvFile = $env:APP_ENV_FILE
$taskPreviousPort = $env:APP_PORT
$taskPreviousUrl = $env:APP_URL
$env:APP_ENV_FILE = $taskEnvFile
if ($PSBoundParameters.ContainsKey('Port')) {
    $env:APP_PORT = [string]$Port
    $env:APP_URL = "http://127.0.0.1:$Port"
}
Push-Location -LiteralPath $taskRoot
try {
    try {
        & docker info --format '{{.ServerVersion}}' *> $null
        $taskDockerReady = $LASTEXITCODE -eq 0
    } catch { $taskDockerReady = $false }
    if (-not $taskDockerReady) {
        if ($Action -ne 'start') { throw 'Docker belum siap. Buka Docker Desktop untuk memeriksa layanan.' }
        Write-Output 'Menyalakan Docker Desktop...'
        & docker desktop start --timeout 120
        if ($LASTEXITCODE -ne 0) { throw 'Docker Desktop belum siap. Buka Docker Desktop lalu coba lagi.' }
    }
    switch ($Action) {
        'start' {
            $taskImage = & docker image ls --quiet researchmate:local
            if ($LASTEXITCODE -ne 0) { throw 'Image lokal tidak dapat diperiksa.' }
            if ($Build -or -not $taskImage) {
                & docker compose --env-file $taskEnvFile build app
                if ($LASTEXITCODE -ne 0) { throw 'Image aplikasi gagal dibangun.' }
            }
            # Init menunggu database, indeks, dan model lalu menjalankan migrasi tanpa menghapus data.
            & docker compose --env-file $taskEnvFile run --rm init
            if ($LASTEXITCODE -ne 0) { throw 'Inisialisasi gagal. Periksa log layanan; data lama tidak dihapus.' }
            & docker compose --env-file $taskEnvFile up -d --wait app worker
            if ($LASTEXITCODE -ne 0) { throw 'Layanan belum siap. Jalankan scripts/researchmate.ps1 logs.' }
            Write-Output 'ResearchMate berjalan. Buka alamat berikut di browser:'
            & docker compose --env-file $taskEnvFile port app 80
            if ($LASTEXITCODE -ne 0) { throw 'Alamat aplikasi tidak dapat dibaca.' }
        }
        'stop' {
            Write-Output 'Menghentikan semua layanan. Worker diberi waktu menyelesaikan tugas aktif; data dan model tetap tersimpan.'
            & docker compose --env-file $taskEnvFile stop
            if ($LASTEXITCODE -ne 0) { throw 'Sebagian layanan belum berhasil dihentikan. Periksa status Docker.' }
        }
        'status' {
            & docker compose --env-file $taskEnvFile ps -a
            if ($LASTEXITCODE -ne 0) { throw 'Status layanan tidak dapat dibaca.' }
        }
        'logs' {
            & docker compose --env-file $taskEnvFile logs --tail=100
            if ($LASTEXITCODE -ne 0) { throw 'Log layanan tidak dapat dibaca.' }
        }
    }
} finally {
    $env:APP_ENV_FILE = $taskPreviousEnvFile
    $env:APP_PORT = $taskPreviousPort
    $env:APP_URL = $taskPreviousUrl
    Pop-Location
}
