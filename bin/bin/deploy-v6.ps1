$ErrorActionPreference = 'Stop'
$removerSource = [IO.Path]::GetFullPath((Split-Path -Parent $PSScriptRoot))
$removerTarget = [IO.Path]::GetFullPath('C:\laragon\www\watermark-remover')
$removerPhp = 'C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe'
if ($removerSource -eq $removerTarget -or -not (Test-Path -LiteralPath (Join-Path $removerTarget 'config/local.php'))) { throw 'Existing separate Laragon installation required.' }
& $removerPhp (Join-Path $removerSource 'bin/production-snapshot.php')
if ($LASTEXITCODE -ne 0) { throw 'Finish active uploads or jobs first.' }
# The application backup captures accounts, settings, encryption key and all media.
Copy-Item -LiteralPath (Join-Path $removerSource 'bin/backup-current.php') -Destination (Join-Path $removerTarget 'bin/backup-current.php') -Force
& $removerPhp (Join-Path $removerTarget 'bin/backup-current.php')
if ($LASTEXITCODE -ne 0) { throw 'Backup failed; deployment stopped.' }
$removerBackup = Join-Path 'C:\laragon\backups\watermark-remover' ('v6-code-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
New-Item -ItemType Directory -Path $removerBackup | Out-Null
$removerFiles = foreach ($removerFile in Get-ChildItem -LiteralPath $removerSource -File -Recurse -Force) {
    $removerRelative = $removerFile.FullName.Substring($removerSource.Length + 1)
    if ($removerRelative -match '^(storage\\|secrets\\|\.env$|\.git\\|config\\(?:local\.php|app\.key)$|tests\\fixtures\\)' -or $removerRelative -match '(^|\\)__pycache__\\' -or $removerFile.Name.StartsWith('qa-')) { continue }
    $removerDestination = [IO.Path]::GetFullPath((Join-Path $removerTarget $removerRelative))
    if (-not $removerDestination.StartsWith($removerTarget+'\',[StringComparison]::OrdinalIgnoreCase)) { throw 'Unsafe deployment destination.' }
    if (Test-Path -LiteralPath $removerDestination) {
        $removerOld = Join-Path $removerBackup $removerRelative
        New-Item -ItemType Directory -Path (Split-Path -Parent $removerOld) -Force | Out-Null
        Copy-Item -LiteralPath $removerDestination -Destination $removerOld
    }
    [pscustomobject]@{Source=$removerFile.FullName; Destination=$removerDestination}
}
$removerMarker=Join-Path $removerTarget 'storage/maintenance'
Set-Content -LiteralPath $removerMarker -Value 'Updating the studio and video care tools. Please try again shortly.'
# The existing supervisor restarts the worker after it exits between jobs.
$removerPidFile=Join-Path $removerTarget 'storage/worker.pid'
$removerOldPid=if(Test-Path -LiteralPath $removerPidFile){(Get-Content -LiteralPath $removerPidFile -Raw|ConvertFrom-Json).pid}else{0}
Set-Content -LiteralPath (Join-Path $removerTarget 'storage/supervisor.stop') -Value 'Upgrade'
Set-Content -LiteralPath (Join-Path $removerTarget 'storage/worker.stop') -Value 'Upgrade'
$removerDeadline=(Get-Date).AddSeconds(40)
while($removerOldPid -and (Get-Process -Id $removerOldPid -ErrorAction SilentlyContinue)) {
    if((Get-Date) -gt $removerDeadline){throw 'Worker did not stop; maintenance remains enabled.'}
    Start-Sleep -Seconds 1
}
foreach($removerFile in $removerFiles) {
    New-Item -ItemType Directory -Path (Split-Path -Parent $removerFile.Destination) -Force | Out-Null
    Copy-Item -LiteralPath $removerFile.Source -Destination $removerFile.Destination -Force
    if((Get-FileHash -LiteralPath $removerFile.Source).Hash -ne (Get-FileHash -LiteralPath $removerFile.Destination).Hash){throw 'Copy integrity check failed.'}
}
& $removerPhp (Join-Path $removerTarget 'bin/migrate-v6.php')
if($LASTEXITCODE -ne 0){throw 'Migration failed; maintenance remains enabled.'}
& $removerPhp (Join-Path $removerSource 'bin/production-snapshot.php') '--verify'
if($LASTEXITCODE -ne 0){throw 'Preservation check failed; maintenance remains enabled.'}
foreach($removerName in @('maintenance','supervisor.stop','worker.stop')) {
    $removerPath=Join-Path $removerTarget ('storage/'+$removerName)
    if(Test-Path -LiteralPath $removerPath){Remove-Item -LiteralPath $removerPath}
}
$removerSupervisor=Join-Path $removerTarget 'bin/worker-supervisor.ps1'
Start-Process -FilePath 'powershell.exe' -ArgumentList ('-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "'+$removerSupervisor+'"') -WorkingDirectory $removerTarget -WindowStyle Hidden
Write-Output ('Deployed v6. Previous code: '+$removerBackup)
