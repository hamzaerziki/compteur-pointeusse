param()
$ErrorActionPreference = "Stop"
$root = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
$php = (Get-Command php -ErrorAction Stop).Source
$npm = (Get-Command npm.cmd -ErrorAction SilentlyContinue)
if (-not $npm) { $npm = Get-Command npm -ErrorAction Stop }
$npmPath = $npm.Source

Write-Host "== Monitoring App =="
Write-Host "Root: $root"

# Build frontend if missing
$distIndex = Join-Path $root "frontend\dist\index.html"
if (!(Test-Path -LiteralPath $distIndex)) {
  Write-Host "Frontend build not found. Building..."
  Push-Location (Join-Path $root "frontend")
  try {
    if (!(Test-Path -LiteralPath "node_modules")) { & $npmPath install --no-audit --no-fund }
    & $npmPath run build
  } finally { Pop-Location }
}

Write-Host ""
Write-Host "Starting server: http://127.0.0.1:8080"
Write-Host "Press Ctrl+C to stop."
Set-Location -LiteralPath $root
& $php -S 127.0.0.1:8080 index.php
