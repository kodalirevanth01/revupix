$ErrorActionPreference = 'Stop'
$removerSource = Split-Path -Parent $PSScriptRoot
$removerTarget = 'C:\laragon\www\watermark-remover'
$removerBackup = Join-Path 'C:\laragon\backups\watermark-remover' ('onboarding-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
# Copy dependencies before the entry page. No configuration, database or media changes.
$removerFiles = @(
    'public/studio-shell.php',
    'public/assets/onboarding.css',
    'public/assets/site.js',
    'public/assets/studio.js',
    'public/product-api.php',
    'public/app.php',
    'public/index.php'
)
if (-not (Test-Path -LiteralPath (Join-Path $removerTarget 'config/local.php'))) { throw 'Existing installation required.' }
foreach ($removerRelative in $removerFiles) {
    if (-not (Test-Path -LiteralPath (Join-Path $removerSource $removerRelative))) { throw "Source missing: $removerRelative" }
}
New-Item -ItemType Directory -Path $removerBackup | Out-Null
$removerManifest = foreach ($removerRelative in $removerFiles) {
    $removerCurrent = Join-Path $removerTarget $removerRelative
    $removerExisted = Test-Path -LiteralPath $removerCurrent
    if ($removerExisted) {
        $removerCopy = Join-Path $removerBackup $removerRelative
        New-Item -ItemType Directory -Path (Split-Path -Parent $removerCopy) -Force | Out-Null
        Copy-Item -LiteralPath $removerCurrent -Destination $removerCopy
    }
    [pscustomobject]@{ File = $removerRelative; Existed = $removerExisted }
}
$removerManifest | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $removerBackup 'manifest.json') -Encoding UTF8
foreach ($removerRelative in $removerFiles) {
    $removerFrom = Join-Path $removerSource $removerRelative
    $removerTo = Join-Path $removerTarget $removerRelative
    Copy-Item -LiteralPath $removerFrom -Destination $removerTo -Force
    if ((Get-FileHash -LiteralPath $removerFrom).Hash -ne (Get-FileHash -LiteralPath $removerTo).Hash) { throw "Copy verification failed: $removerRelative" }
}
Write-Output ('Deployed ' + $removerFiles.Count + ' onboarding files. Backup: ' + $removerBackup)
