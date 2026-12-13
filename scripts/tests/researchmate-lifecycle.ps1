# Pengujian kontrak perintah tanpa memulai atau menghentikan container sungguhan.
$ErrorActionPreference = 'Stop'
$taskScript = Join-Path (Split-Path -Parent $PSScriptRoot) 'researchmate.ps1'
$taskConfig = [IO.Path]::GetTempFileName()
$taskCalls = [Collections.Generic.List[string]]::new()
$taskFailure = ''
$taskImageMissing = $false
$taskOriginalLocation = (Get-Location).Path
$taskOriginalEnv = @($env:APP_ENV_FILE, $env:APP_PORT, $env:APP_URL)

function docker {
    $taskCommand = $args -join ' '
    $taskCalls.Add($taskCommand)
    $global:LASTEXITCODE = 0
    if ($taskCommand.StartsWith('image ls') -and -not $taskImageMissing) { 'mock-image-id' }
    if ($taskFailure -and $taskCommand.Contains($taskFailure)) {
        $global:LASTEXITCODE = 1
    }
}

function Assert-True([bool]$Condition, [string]$Message) {
    if (-not $Condition) { throw $Message }
}

try {
    $env:APP_ENV_FILE = 'existing-config'
    $env:APP_PORT = '8123'
    $env:APP_URL = 'http://127.0.0.1:8123'
    & $taskScript start -EnvFile $taskConfig -Port 8001
    Assert-True ($taskCalls.Count -eq 5) 'Start harus memeriksa Docker/image, init, up, dan port.'
    Assert-True ($taskCalls[2].EndsWith('run --rm init')) 'Migrasi harus mendahului layanan HTTP/worker.'
    Assert-True ($taskCalls[3].EndsWith('up -d --wait app worker')) 'Start harus menunggu seluruh dependensi siap.'
    Assert-True ($env:APP_ENV_FILE -eq 'existing-config' -and $env:APP_PORT -eq '8123' -and $env:APP_URL -eq 'http://127.0.0.1:8123') 'Lingkungan pemanggil harus dipulihkan.'

    $taskCalls.Clear()
    & $taskScript start -Build -EnvFile $taskConfig
    Assert-True ($taskCalls[2].EndsWith('build app')) '-Build harus membangun image sebelum init.'

    $taskCalls.Clear()
    $taskImageMissing = $true
    & $taskScript start -EnvFile $taskConfig
    Assert-True ($taskCalls[2].EndsWith('build app')) 'Instalasi pertama harus membangun image.'
    $taskImageMissing = $false

    foreach ($taskAction in @('stop', 'status', 'logs')) {
        $taskCalls.Clear()
        & $taskScript $taskAction -EnvFile $taskConfig
        Assert-True ($taskCalls.Count -eq 2) "$taskAction tidak boleh memulai layanan atau membangun image."
        Assert-True (-not (($taskCalls -join ' ') -match 'down|--volumes| -v |build| up ')) 'Perintah pengelolaan tidak boleh menghapus data atau menyalakan layanan.'
    }

    $taskCalls.Clear()
    $taskFailure = 'run --rm init'
    $taskCaught = $false
    try { & $taskScript start -EnvFile $taskConfig -Port 8001 } catch { $taskCaught = $true }
    Assert-True $taskCaught 'Kegagalan init harus menggagalkan start.'
    Assert-True ($taskCalls.Count -eq 3) 'Jangan memulai aplikasi setelah init gagal.'
    Assert-True ($env:APP_PORT -eq '8123' -and (Get-Location).Path -eq $taskOriginalLocation) 'Kegagalan tetap harus memulihkan lingkungan dan folder.'

    $taskCalls.Clear()
    $taskFailure = 'info '
    $taskCaught = $false
    try { & $taskScript stop -EnvFile $taskConfig } catch { $taskCaught = $_.Exception.Message.Contains('Docker belum siap') }
    Assert-True $taskCaught 'Docker yang tidak aktif harus memberi petunjuk yang jelas.'
    Assert-True ($taskCalls.Count -eq 1) 'Berhenti lebih awal jika Docker tidak aktif.'
    $taskCalls.Clear()
    & $taskScript start -EnvFile $taskConfig
    Assert-True ($taskCalls[1] -eq 'desktop start --timeout 120' -and $taskCalls[4].EndsWith('up -d --wait app worker')) 'Start dari desktop dingin harus menunggu engine lalu memulai proyek.'
    Write-Output 'Lulus: start, cache image, build, stop/status/logs, kegagalan init/Docker, dan pemulihan lingkungan.'
} finally {
    $env:APP_ENV_FILE = $taskOriginalEnv[0]
    $env:APP_PORT = $taskOriginalEnv[1]
    $env:APP_URL = $taskOriginalEnv[2]
    Remove-Item -LiteralPath $taskConfig
}
