param([string]$PhpBinary = 'C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe')
$ErrorActionPreference = 'Continue'
$removerRoot = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
$removerPhp = $PhpBinary
Set-Location -LiteralPath $removerRoot
$removerMutex = New-Object System.Threading.Mutex($false, 'Local\WatermarkRemoverSupervisor')
try { $removerOwned = $removerMutex.WaitOne(0) } catch [System.Threading.AbandonedMutexException] { $removerOwned = $true }
if (-not $removerOwned) { $removerMutex.Dispose(); exit }
try {
while (-not (Test-Path -LiteralPath (Join-Path $removerRoot 'storage\supervisor.stop'))) {
    & $removerPhp 'worker/suite.php' '--loop' 2>> (Join-Path $removerRoot 'storage\logs\supervisor.log')
    Start-Sleep -Seconds 15
}
} finally { $removerMutex.ReleaseMutex(); $removerMutex.Dispose() }
