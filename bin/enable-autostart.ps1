$ErrorActionPreference = 'Stop'
$removerRoot = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
$removerStartup = [Environment]::GetFolderPath('Startup')
$removerLaunchFile = Join-Path $removerStartup 'Watermark Remover.vbs'
$removerSupervisor = Join-Path $removerRoot 'bin\worker-supervisor.ps1'
$removerCommand = 'powershell.exe -NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File "' + $removerSupervisor + '"'
$removerVbs = 'CreateObject("WScript.Shell").Run "' + $removerCommand.Replace('"','""') + '", 0, False'
if (Test-Path -LiteralPath $removerLaunchFile) {
    $existing = Get-Content -LiteralPath $removerLaunchFile -Raw
    if ($existing -notmatch 'worker-supervisor\.ps1') { throw 'A different startup item uses this name.' }
}
Set-Content -LiteralPath $removerLaunchFile -Value $removerVbs -Encoding ASCII
Write-Output 'Worker startup enabled for this Windows user. It waits for Laragon MySQL and restarts after failures.'
