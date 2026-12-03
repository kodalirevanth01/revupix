param([int]$OldWorkerId = 0)
$ErrorActionPreference = 'Stop'
$removerSource = [IO.Path]::GetFullPath((Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)))
$removerTarget = [IO.Path]::GetFullPath('C:\laragon\www\watermark-remover')
$removerPhp = 'C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe'
if ($removerSource -eq $removerTarget -or -not (Test-Path -LiteralPath (Join-Path $removerTarget 'config\local.php'))) { throw 'Run from the source workspace against the existing Laragon installation.' }
& $removerPhp (Join-Path $removerSource 'bin\production-snapshot.php')
if ($LASTEXITCODE -ne 0) { throw 'Production is busy or snapshot failed.' }
& $removerPhp (Join-Path $removerSource 'bin\prepare-upgrade.php')
if ($LASTEXITCODE -ne 0) { throw 'Backup failed. Upgrade stopped.' }
& $removerPhp (Join-Path $removerSource 'bin\production-snapshot.php') '--verify'
if ($LASTEXITCODE -ne 0) { throw 'Production changed while backing up. Upgrade stopped.' }
if ($OldWorkerId) {
    $removerProcess = Get-CimInstance Win32_Process -Filter "ProcessId = $OldWorkerId"
    if ($removerProcess.ExecutablePath -ne $removerPhp -or $removerProcess.CommandLine -notmatch 'worker[/\\]queue\.php\s+--loop') { throw 'Old worker identity does not match.' }
    Stop-Process -Id $OldWorkerId
}
$removerMarker = Join-Path $removerTarget 'storage\maintenance'
Set-Content -LiteralPath $removerMarker -Value 'Updating Watermark Remover. Please try again shortly.'
Copy-Item -LiteralPath (Join-Path $removerSource 'app\bootstrap.php') -Destination (Join-Path $removerTarget 'app\bootstrap.php') -Force
foreach ($removerFile in Get-ChildItem -LiteralPath $removerSource -Recurse -File -Force) {
    $removerRelative = $removerFile.FullName.Substring($removerSource.Length + 1)
    if ($removerRelative -match '^(storage\\|config\\(?:local\.php|app\.key)$|tests\\fixtures\\|\.git\\)' -or $removerRelative -match '(^|\\)__pycache__\\') { continue }
    $removerDestination = [IO.Path]::GetFullPath((Join-Path $removerTarget $removerRelative))
    if (-not $removerDestination.StartsWith($removerTarget + '\', [StringComparison]::OrdinalIgnoreCase)) { throw 'Unsafe deployment destination.' }
    New-Item -ItemType Directory -Path (Split-Path -Parent $removerDestination) -Force | Out-Null
    Copy-Item -LiteralPath $removerFile.FullName -Destination $removerDestination -Force
}
& $removerPhp (Join-Path $removerTarget 'bin\migrate-v2.php')
if ($LASTEXITCODE -ne 0) { throw 'Migration failed. Maintenance remains enabled; restore the saved backup.' }
& $removerPhp (Join-Path $removerSource 'bin\production-snapshot.php') '--verify'
if ($LASTEXITCODE -ne 0) { throw 'Preservation check failed. Maintenance remains enabled for inspection.' }
Remove-Item -LiteralPath $removerMarker
& (Join-Path $removerTarget 'bin\enable-autostart.ps1')
$removerSupervisor = Join-Path $removerTarget 'bin\worker-supervisor.ps1'
Start-Process -FilePath 'powershell.exe' -ArgumentList ('-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "' + $removerSupervisor + '"') -WorkingDirectory $removerTarget -WindowStyle Hidden
Write-Output 'Watermark Remover v2 deployed. Worker supervision and Windows sign-in startup enabled.'
