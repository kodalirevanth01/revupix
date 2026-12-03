$ErrorActionPreference='Stop'
$releaseSource=[IO.Path]::GetFullPath((Split-Path -Parent $PSScriptRoot))
$releaseTarget=[IO.Path]::GetFullPath('C:\laragon\www\watermark-remover')
$releasePhp='C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe'
$marker=Join-Path $releaseTarget 'storage/maintenance'
if(Test-Path -LiteralPath $marker){throw 'Another operation has maintenance enabled.'}
& $releasePhp (Join-Path $PSScriptRoot 'product-release-snapshot.php');if($LASTEXITCODE -ne 0){throw 'Finish active work before upgrading.'}
$backup=Join-Path 'C:\laragon\backups\watermark-studio-unified' ('v8-'+(Get-Date -Format 'yyyyMMdd-HHmmss'))
New-Item -ItemType Directory -Path $backup -Force | Out-Null
Set-Content -LiteralPath $marker -Value 'Upgrading your studio. Please try again shortly.'
Set-Content -LiteralPath (Join-Path $releaseTarget 'storage/supervisor.stop') -Value 'v8 upgrade'
Set-Content -LiteralPath (Join-Path $releaseTarget 'storage/suite.stop') -Value 'v8 upgrade'
$deadline=(Get-Date).AddSeconds(55)
do{
 $running=@(Get-CimInstance Win32_Process -Filter "Name='php.exe' OR Name='powershell.exe'" | Where-Object {$_.CommandLine -and $_.ProcessId -ne $PID -and $_.CommandLine -match 'watermark-remover.+(worker-supervisor|worker[\\/]suite|worker[\\/]queue)'})
 if(-not $running.Count){break};if((Get-Date)-gt $deadline){throw 'Workers have not stopped; maintenance remains enabled.'};Start-Sleep -Seconds 1
}while($true)
& $releasePhp (Join-Path $PSScriptRoot 'backup-v8-release.php') $backup;if($LASTEXITCODE -ne 0){throw 'Database backup failed.'}
$files=@(Get-ChildItem -LiteralPath $releaseSource -Recurse -File -Force | Where-Object {
 $rel=$_.FullName.Substring($releaseSource.Length+1)
 $rel -notmatch '^(storage|secrets|\.git|tests)\\|(^|\\)(storage|tools|__pycache__)\\|(^|\\)(local\.php|auth\.key|app\.key|\.env)$' -and -not $_.Name.StartsWith('qa-')
})
$manifest=@()
foreach($file in $files){
 $rel=$file.FullName.Substring($releaseSource.Length+1);$target=[IO.Path]::GetFullPath((Join-Path $releaseTarget $rel))
 if(-not $target.StartsWith($releaseTarget+'\',[StringComparison]::OrdinalIgnoreCase)){throw 'Unsafe deployment target.'}
 $existed=Test-Path -LiteralPath $target -PathType Leaf
 if($existed){$saved=Join-Path $backup ('code\'+$rel);New-Item -ItemType Directory -Path (Split-Path -Parent $saved) -Force|Out-Null;Copy-Item -LiteralPath $target -Destination $saved;if((Get-FileHash -LiteralPath $target).Hash-ne(Get-FileHash -LiteralPath $saved).Hash){throw 'Code backup checksum failed.'}}
 $manifest+=@{path=$rel;existed=$existed}
}
$manifest|ConvertTo-Json|Set-Content -LiteralPath (Join-Path $backup 'manifest.json') -Encoding UTF8
foreach($file in $files){$rel=$file.FullName.Substring($releaseSource.Length+1);$target=Join-Path $releaseTarget $rel;New-Item -ItemType Directory -Path (Split-Path -Parent $target) -Force|Out-Null;Copy-Item -LiteralPath $file.FullName -Destination $target -Force;if((Get-FileHash -LiteralPath $target).Hash-ne(Get-FileHash -LiteralPath $file.FullName).Hash){throw 'Release copy checksum failed.'}}
& $releasePhp (Join-Path $releaseTarget 'bin/migrate-v8.php');if($LASTEXITCODE -ne 0){throw 'Migration failed; maintenance and private backup retained.'}
& $releasePhp (Join-Path $PSScriptRoot 'product-release-snapshot.php') --verify;if($LASTEXITCODE -ne 0){throw 'Preservation check failed; maintenance retained.'}
Copy-Item -LiteralPath (Join-Path $releaseSource 'storage/tmp/v71-preservation.json') -Destination (Join-Path $backup 'preservation.json')
foreach($rel in @('storage/maintenance','storage/supervisor.stop','storage/suite.stop','storage/worker.stop')){$path=[IO.Path]::GetFullPath((Join-Path $releaseTarget $rel));if(-not $path.StartsWith($releaseTarget+'\',[StringComparison]::OrdinalIgnoreCase)){throw 'Unsafe marker path.'};if(Test-Path -LiteralPath $path){Remove-Item -LiteralPath $path}}
Start-Process -FilePath 'powershell.exe' -ArgumentList @('-NoProfile','-ExecutionPolicy','Bypass','-File',(Join-Path $releaseTarget 'bin/worker-supervisor.ps1')) -WindowStyle Hidden
Write-Output ('v8 deployed. Verified private backup: '+$backup)
