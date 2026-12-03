$ErrorActionPreference='Stop'
$releaseSource=[IO.Path]::GetFullPath((Split-Path -Parent $PSScriptRoot))
$releaseTarget=[IO.Path]::GetFullPath('C:\laragon\www\watermark-remover')
$releasePhp='C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe'
$releaseFiles=@(
 'app/features.php','app/unified-entry.php',
 'modules/brand/app/unified.php','modules/brand/app/premium-api.php','modules/brand/app/studio-api.php',
 'modules/brand/public/index.php','modules/brand/public/assets/app.js','modules/brand/public/assets/premium.js',
 'public/product-api.php','public/index.php','public/site-layout.php','public/app.php','public/privacy.php','public/terms.php',
 'public/assets/site.js','public/assets/suite.js','public/assets/suite-demo.js','public/assets/studio.js',
 'public/assets/pages.js','public/assets/studio.css','public/assets/suite-brand.js','public/assets/suite-brand.css',
 'public/assets/product-site.css','public/assets/studio-landscape.png','public/brand/assets/app.js','public/brand/assets/premium.js',
 'README.md','PRODUCT_V71.md','DEPLOY_HOSTING.md','bin/verify-unified-live.php'
)
foreach($rel in $releaseFiles){if(-not(Test-Path -LiteralPath (Join-Path $releaseSource $rel) -PathType Leaf)){throw "Missing release file: $rel"}}
$releaseMarker=Join-Path $releaseTarget 'storage/maintenance'
if(Test-Path -LiteralPath $releaseMarker){throw 'Another operation already has maintenance enabled.'}
$releaseBackup=Join-Path 'C:\laragon\backups\watermark-studio-unified' ('v71-code-'+(Get-Date -Format 'yyyyMMdd-HHmmss'))
New-Item -ItemType Directory -Path $releaseBackup -Force | Out-Null
$releaseManifest=@()
foreach($rel in $releaseFiles){
 $target=[IO.Path]::GetFullPath((Join-Path $releaseTarget $rel))
 if(-not $target.StartsWith($releaseTarget+'\',[StringComparison]::OrdinalIgnoreCase)){throw 'Invalid deployment target.'}
 $existed=Test-Path -LiteralPath $target -PathType Leaf
 if($existed){$saved=Join-Path $releaseBackup $rel;New-Item -ItemType Directory -Path (Split-Path -Parent $saved) -Force | Out-Null;Copy-Item -LiteralPath $target -Destination $saved;if((Get-FileHash -LiteralPath $target).Hash -ne (Get-FileHash -LiteralPath $saved).Hash){throw 'Backup checksum mismatch.'}}
 $releaseManifest+=@{path=$rel;existed=$existed}
}
$releaseManifest | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $releaseBackup 'manifest.json') -Encoding UTF8
Set-Content -LiteralPath $releaseMarker -Value 'Updating your studio. Please try again shortly.'
try{
 & $releasePhp (Join-Path $PSScriptRoot 'product-release-snapshot.php');if($LASTEXITCODE -ne 0){throw 'Active work or snapshot failure; no code copied.'}
 foreach($rel in $releaseFiles){$target=Join-Path $releaseTarget $rel;New-Item -ItemType Directory -Path (Split-Path -Parent $target) -Force | Out-Null;Copy-Item -LiteralPath (Join-Path $releaseSource $rel) -Destination $target -Force;if((Get-FileHash -LiteralPath $target).Hash -ne (Get-FileHash -LiteralPath (Join-Path $releaseSource $rel)).Hash){throw "Release copy mismatch: $rel"}}
 & $releasePhp (Join-Path $PSScriptRoot 'product-release-snapshot.php') --verify;if($LASTEXITCODE -ne 0){throw 'Data preservation verification failed.'}
 Copy-Item -LiteralPath (Join-Path $releaseSource 'storage/tmp/v71-preservation.json') -Destination (Join-Path $releaseBackup 'preservation.json')
}catch{
 foreach($item in $releaseManifest){$target=[IO.Path]::GetFullPath((Join-Path $releaseTarget $item.path));if(-not $target.StartsWith($releaseTarget+'\',[StringComparison]::OrdinalIgnoreCase)){throw 'Unsafe rollback target.'};if($item.existed){Copy-Item -LiteralPath (Join-Path $releaseBackup $item.path) -Destination $target -Force}elseif(Test-Path -LiteralPath $target -PathType Leaf){Remove-Item -LiteralPath $target}}
 throw
}finally{Remove-Item -LiteralPath $releaseMarker}
Write-Output ('Updated '+$releaseFiles.Count+' code/assets files. Verified backup: '+$releaseBackup)
