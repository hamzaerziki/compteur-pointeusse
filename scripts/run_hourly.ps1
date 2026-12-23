param()
$ErrorActionPreference = "Stop"
$root = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
$php = (Get-Command php -ErrorAction Stop).Source
$logDir = Join-Path $root "app\logs"
if (!(Test-Path -LiteralPath $logDir)) { New-Item -ItemType Directory -Force -Path $logDir | Out-Null }
$stamp = Get-Date -Format "yyyyMMdd"
$logFile = Join-Path $logDir "hourly-$stamp.log"
"==== $(Get-Date -Format 'yyyy-MM-dd HH:mm:ss') START ====" | Out-File -FilePath $logFile -Append -Encoding utf8
try {
  & $php (Join-Path $root "run.php") --compteur-health *>> $logFile
  $code = $LASTEXITCODE
} catch {
  "ERROR: $($_.Exception.Message)" | Out-File -FilePath $logFile -Append -Encoding utf8
  $code = 1
}
"==== $(Get-Date -Format 'yyyy-MM-dd HH:mm:ss') END (exit=$code) ====" | Out-File -FilePath $logFile -Append -Encoding utf8
exit $code
