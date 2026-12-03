$ErrorActionPreference = 'Stop'
$suiteSource=[IO.Path]::GetFullPath((Split-Path -Parent $PSScriptRoot))
$suiteTarget='C:\laragon\www\watermark-remover'
$suiteLegacy='C:\laragon\www\WatermarkStudio'
$suitePhp='C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe'
$suiteHelper=Join-Path $PSScriptRoot 'suite-migration.php'
function Run-SuitePhp([string[]]$Parameters){ & $suitePhp @Parameters; if($LASTEXITCODE -ne 0){throw 'PHP migration step failed; inspect the backup and maintenance state.'} }
Run-SuitePhp @($suiteHelper,'preflight')
if((Get-PSDrive C).Free -lt 4GB){throw 'At least 4 GB free space is required for verified backups and independent processing tools.'}
$suiteBackup=Join-Path 'C:\laragon\backups\watermark-studio-unified' (Get-Date -Format 'yyyyMMdd-HHmmss')
New-Item -ItemType Directory -Path $suiteBackup -Force | Out-Null
# Stop between jobs, without terminating an encoder or an unrelated PHP process.
Set-Content -LiteralPath (Join-Path $suiteTarget 'storage/supervisor.stop') -Value 'Unified upgrade'
Set-Content -LiteralPath (Join-Path $suiteTarget 'storage/worker.stop') -Value 'Unified upgrade'
Run-SuitePhp @($suiteHelper,'stop',$suiteBackup)
$suiteOldPids=@()
if(Test-Path -LiteralPath (Join-Path $suiteTarget 'storage/worker.pid')){$suiteOldPids+=((Get-Content -LiteralPath (Join-Path $suiteTarget 'storage/worker.pid') -Raw|ConvertFrom-Json).pid)}
$suiteOldPids+=[int](Get-Content -LiteralPath (Join-Path $suiteBackup 'legacy-worker.pid') -Raw)
$suiteDeadline=(Get-Date).AddSeconds(45)
do {
 $suiteProcesses=@(Get-CimInstance Win32_Process -Filter "Name='php.exe' OR Name='powershell.exe'" | Where-Object { $_.CommandLine -and $_.ProcessId -ne $PID -and ($_.CommandLine -match 'watermark-remover.+worker-supervisor|watermark-remover.+worker[\\/]queue|WatermarkStudio.+worker[\\/]queue') })
 $suiteOldWorkers=@($suiteOldPids | Where-Object {$_ -gt 0} | ForEach-Object { Get-Process -Id $_ -ErrorAction SilentlyContinue } | Where-Object {$_.ProcessName -eq 'php'})
 if(-not $suiteProcesses.Count -and -not $suiteOldWorkers.Count){break}; if((Get-Date) -gt $suiteDeadline){throw 'A legacy worker is still running; no application files were changed.'}; Start-Sleep -Seconds 1
}while($true)
Set-Content -LiteralPath (Join-Path $suiteTarget 'storage/maintenance') -Value 'Combining your creative workspace. Please try again shortly.'
$suiteOldHtaccess=[IO.File]::ReadAllBytes((Join-Path $suiteLegacy 'public/.htaccess'))
Set-Content -LiteralPath (Join-Path $suiteLegacy 'public/.htaccess') -Value "RewriteEngine On`nRewriteRule ^ - [R=503,L]" -Encoding ascii
Run-SuitePhp @($suiteHelper,'snapshot',$suiteBackup)
foreach($suitePair in @(@('clean',$suiteTarget),@('brand',$suiteLegacy))){
 $suiteRoot=$suitePair[1]; $suiteDestination=Join-Path $suiteBackup $suitePair[0]
 foreach($suiteFile in Get-ChildItem -LiteralPath $suiteRoot -File -Recurse -Force){
  $suiteRelative=$suiteFile.FullName.Substring($suiteRoot.Length+1)
  if($suiteRelative -match '^tools\\|^\.git\\|(^|\\)__pycache__\\'){continue}
  if($suiteRelative -match '^storage\\' -and $suiteRelative -notmatch '^storage\\(uploads|outputs|thumbs|previews|exports)\\'){continue}
  $suiteCopy=Join-Path $suiteDestination $suiteRelative;New-Item -ItemType Directory -Path (Split-Path -Parent $suiteCopy) -Force | Out-Null
  Copy-Item -LiteralPath $suiteFile.FullName -Destination $suiteCopy
  if((Get-FileHash -LiteralPath $suiteFile.FullName).Hash -ne (Get-FileHash -LiteralPath $suiteCopy).Hash){throw 'Backup copy verification failed.'}
 }
}
[IO.File]::WriteAllBytes((Join-Path $suiteBackup 'brand/public/.htaccess'),$suiteOldHtaccess)
foreach($suiteFile in Get-ChildItem -LiteralPath $suiteSource -File -Recurse -Force){
 $suiteRelative=$suiteFile.FullName.Substring($suiteSource.Length+1)
 if($suiteRelative -match '^(storage|secrets|\.git|tests)\\|(^|\\)(storage|tools|__pycache__)\\|(^|\\)(local\.php|auth\.key|app\.key|\.env)$' -or $suiteFile.Name.StartsWith('qa-')){continue}
 $suiteCopy=[IO.Path]::GetFullPath((Join-Path $suiteTarget $suiteRelative));if(-not $suiteCopy.StartsWith($suiteTarget+'\',[StringComparison]::OrdinalIgnoreCase)){throw 'Unsafe deployment target.'}
 New-Item -ItemType Directory -Path (Split-Path -Parent $suiteCopy) -Force | Out-Null;Copy-Item -LiteralPath $suiteFile.FullName -Destination $suiteCopy -Force
 if((Get-FileHash -LiteralPath $suiteFile.FullName).Hash -ne (Get-FileHash -LiteralPath $suiteCopy).Hash){throw 'Deployment copy verification failed.'}
}
$suiteTools=Join-Path $suiteTarget 'modules/brand/tools';New-Item -ItemType Directory -Path $suiteTools -Force | Out-Null
& robocopy (Join-Path $suiteLegacy 'tools') $suiteTools /E /COPY:DAT /R:1 /W:1 /NFL /NDL /NJH /NJS /NP
if($LASTEXITCODE -ge 8){throw 'Processing tools could not be copied.'}
Run-SuitePhp @((Join-Path $suiteTarget 'bin/migrate-v7.php'))
Run-SuitePhp @((Join-Path $suiteTarget 'bin/import-studio.php'),('--from='+$suiteLegacy),'--apply')
Run-SuitePhp @($suiteHelper,'configure')
Run-SuitePhp @($suiteHelper,'verify',$suiteBackup)
# Keep the old installation and database as a rollback copy; its public routes now use one product.
Set-Content -LiteralPath (Join-Path $suiteLegacy 'public/.htaccess') -Value "Options -Indexes`nRewriteEngine On`nRewriteRule ^(.*)$ /watermark-remover/public/brand/`$1 [R=307,L,NE]" -Encoding ascii
Set-Content -LiteralPath (Join-Path $suiteLegacy 'index.php') -Value "<?php header('Location: /watermark-remover/public/', true, 302); exit;" -Encoding ascii
Set-Content -LiteralPath (Join-Path $suiteLegacy 'start-studio.ps1') -Value "& 'C:\laragon\www\watermark-remover\start-watermark-remover.ps1'" -Encoding ascii
Set-Content -LiteralPath (Join-Path $suiteLegacy 'start-worker.cmd') -Value "@echo off`npowershell.exe -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File C:\laragon\www\watermark-remover\bin\worker-supervisor.ps1" -Encoding ascii
foreach($suiteName in @('maintenance','supervisor.stop','worker.stop','suite.stop')){ $suiteMarker=[IO.Path]::GetFullPath((Join-Path $suiteTarget ('storage/'+$suiteName)));if(-not $suiteMarker.StartsWith($suiteTarget+'\storage\',[StringComparison]::OrdinalIgnoreCase)){throw 'Unsafe marker path.'};if(Test-Path -LiteralPath $suiteMarker){Remove-Item -LiteralPath $suiteMarker} }
$suiteSupervisor=Join-Path $suiteTarget 'bin/worker-supervisor.ps1'
Start-Process -FilePath 'powershell.exe' -ArgumentList ('-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "'+$suiteSupervisor+'"') -WorkingDirectory $suiteTarget -WindowStyle Hidden
Write-Output ('Unified product deployed. Verified rollback backup: '+$suiteBackup)
