# Kompatibilitas perintah lama: bangun source terbaru lalu gunakan pengelola Docker bersama.
param(
    [ValidateRange(1, 65535)][int]$Port,
    [string]$EnvFile
)

$ErrorActionPreference = 'Stop'
& (Join-Path $PSScriptRoot 'researchmate.ps1') start -Build @PSBoundParameters
