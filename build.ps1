param(
    [switch]$CopyToDesktop
)

$ErrorActionPreference = 'Stop'

# Garantir working directory na raiz do projeto
Set-Location -Path $PSScriptRoot

# Corrigir ComSpec se C:\Windows\System32\cmd.exe não existir
if (-not (Test-Path "$env:ComSpec")) {
    $fallbackCmd = 'C:\Windows\SysWOW64\cmd.exe'
    if (Test-Path $fallbackCmd) {
        $env:ComSpec = $fallbackCmd
    }
}

$pkg = Get-Content -Path (Join-Path $PSScriptRoot 'package.json') -Raw | ConvertFrom-Json
$version = $pkg.version

Write-Host "=====================================================" -ForegroundColor Cyan
Write-Host "  RotinaBoot Dual Build — v$version" -ForegroundColor Cyan
Write-Host "  1) Windows ISO Edition : RotinaBoot $version.exe" -ForegroundColor White
Write-Host "  2) macOS DMG/ISO Edition: rotinaboot-macos-$version.exe" -ForegroundColor Magenta
Write-Host "=====================================================" -ForegroundColor Cyan

if (-not (Test-Path (Join-Path $PSScriptRoot 'node_modules'))) {
    Write-Host "`n[0/4] A instalar dependências..." -ForegroundColor Yellow
    npm ci --prefer-offline
    if ($LASTEXITCODE -ne 0) { throw "Falha ao instalar dependências." }
}

Write-Host "`n[1/4] A verificar TypeScript..." -ForegroundColor Yellow
& node .\node_modules\typescript\bin\tsc --noEmit
if ($LASTEXITCODE -ne 0) { throw "Erro de TypeScript detetado." }

# ── BUILD 1: Edição Windows (.ISO Windows) ───────────────────────────────────
Write-Host "`n[2/4] A compilar edição Windows (RotinaBoot $version.exe)..." -ForegroundColor Blue
$env:VITE_APP_EDITION = 'windows'
& node .\node_modules\vite\bin\vite.js build
if ($LASTEXITCODE -ne 0) { throw "Vite build (Windows) falhou." }

& node .\node_modules\electron-builder\cli.js build --windows --config electron-builder.windows.json
if ($LASTEXITCODE -ne 0) { throw "Electron Builder (Windows) falhou." }

# ── BUILD 2: Edição macOS (.DMG / .ISO macOS) ────────────────────────────────
Write-Host "`n[3/4] A compilar edição macOS (rotinaboot-macos-$version.exe)..." -ForegroundColor Magenta
$env:VITE_APP_EDITION = 'macos'
& node .\node_modules\vite\bin\vite.js build
if ($LASTEXITCODE -ne 0) { throw "Vite build (macOS) falhou." }

& node .\node_modules\electron-builder\cli.js build --windows --config electron-builder.macos.json
if ($LASTEXITCODE -ne 0) { throw "Electron Builder (macOS) falhou." }

# Repor variável de ambiente
Remove-Item Env:VITE_APP_EDITION -ErrorAction SilentlyContinue

# ── VERIFICAÇÃO FINAL ────────────────────────────────────────────────────────
Write-Host "`n[4/4] A verificar executáveis gerados..." -ForegroundColor Green

$winExe = Join-Path $PSScriptRoot "dist-electron\RotinaBoot $version.exe"
$macExe = Join-Path $PSScriptRoot "dist-electron\rotinaboot-macos-$version.exe"

if (-not (Test-Path $winExe)) { throw "Executável Windows não encontrado: $winExe" }
if (-not (Test-Path $macExe)) { throw "Executável macOS não encontrado: $macExe" }

$outputs = @(Get-Item $winExe; Get-Item $macExe)
$outputs | Select-Object Name, @{Name='SizeMB';Expression={[math]::Round($_.Length / 1MB, 2)}}, LastWriteTime | Format-Table -AutoSize

if ($CopyToDesktop) {
    $desktop = [Environment]::GetFolderPath('Desktop')
    Copy-Item -Path $winExe -Destination (Join-Path $desktop "RotinaBoot $version.exe") -Force
    Copy-Item -Path $macExe -Destination (Join-Path $desktop "rotinaboot-macos-$version.exe") -Force
    Write-Host "Executáveis copiados para: $desktop" -ForegroundColor Green
}

Write-Host "Build concluído com sucesso!" -ForegroundColor Green
