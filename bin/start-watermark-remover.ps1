[CmdletBinding()]
param(
    [switch]$NoBrowser,
    [switch]$CheckOnly,
    [string]$LaragonRoot = 'C:\laragon'
)
$ErrorActionPreference = 'Stop'
$studioRoot = $PSScriptRoot
$studioUrl = 'http://localhost/watermark-remover/public/'

function Get-LaragonExecutable([string]$pattern) {
    $found = @(Get-Item -Path (Join-Path $LaragonRoot $pattern) -ErrorAction SilentlyContinue)
    if ($found.Count -ne 1) {
        throw "Expected one Laragon executable matching $pattern. Select the installed version in Laragon and start its services."
    }
    return $found[0].FullName
}

function Test-LocalPort([int]$port) {
    $client = New-Object Net.Sockets.TcpClient
    try {
        $result = $client.BeginConnect('127.0.0.1', $port, $null, $null)
        if (-not $result.AsyncWaitHandle.WaitOne(300)) { return $false }
        $client.EndConnect($result)
        return $true
    } catch { return $false } finally { $client.Dispose() }
}

function Start-LocalService([string]$name, [int]$port, [string]$binary, [string[]]$serviceArgs) {
    if (Test-LocalPort $port) { return }
    if ($CheckOnly) { throw "$name is offline on port $port." }
    $existing = @(Get-Process -Name ([IO.Path]::GetFileNameWithoutExtension($binary)) -ErrorAction SilentlyContinue |
        Where-Object { $_.Path -eq $binary })
    if (-not $existing.Count) {
        $serviceProcess = Start-Process -FilePath $binary -WorkingDirectory (Split-Path -Parent $binary) -ArgumentList $serviceArgs -WindowStyle Hidden -PassThru
    }
    $deadline = (Get-Date).AddSeconds(60)
    do {
        Start-Sleep -Milliseconds 500
        if (Test-LocalPort $port) { return }
        if ($serviceProcess -and $serviceProcess.HasExited) { break }
    } while ((Get-Date) -lt $deadline)
    throw "$name did not start on port $port. Check the Laragon $name error log."
}

$launchMutex = New-Object Threading.Mutex($false, 'Local\WatermarkRemoverLaunch')
try {
    try { $owned = $launchMutex.WaitOne(0) } catch [Threading.AbandonedMutexException] { $owned = $true }
    if (-not $owned) { throw 'Watermark Studio is already starting.' }
    if (Test-Path -LiteralPath (Join-Path $studioRoot 'storage/maintenance')) { throw 'Finish the active maintenance operation first.' }
    $phpModule = Join-Path $LaragonRoot 'etc/apache2/mod_php.conf'
    $phpDirectory = Select-String -LiteralPath $phpModule -Pattern '^\s*PHPIniDir\s+"([^"]+)"' | Select-Object -First 1
    if ($phpDirectory) {
        $php = Join-Path $phpDirectory.Matches[0].Groups[1].Value 'php.exe'
        if (-not (Test-Path -LiteralPath $php -PathType Leaf)) { throw 'The PHP version selected by Laragon is missing.' }
    } else {
        $php = Get-LaragonExecutable 'bin/php/*/php.exe'
    }
    $runtimeCheck = Join-Path $studioRoot 'bin/laragon-check.php'
    $healthCheck = Join-Path $studioRoot 'bin/health.php'
    $portText = & $php $runtimeCheck database-port
    if ($LASTEXITCODE -ne 0) { throw 'Check the local application database configuration.' }
    $dbPort = [int]$portText
    & $php $runtimeCheck
    if ($LASTEXITCODE -ne 0) { throw 'Fix the media runtime reported above, then run this launcher again.' }
    if (-not (Test-LocalPort $dbPort)) {
        $mysql = Get-LaragonExecutable 'bin/mysql/*/bin/mysqld.exe'
        $mysqlRoot = Split-Path -Parent (Split-Path -Parent $mysql)
        $options = Join-Path $mysqlRoot 'my.ini'
        if (-not (Test-Path -LiteralPath $options -PathType Leaf)) { throw 'The installed MySQL server has no my.ini.' }
        Start-LocalService 'MySQL' $dbPort $mysql @("--defaults-file=`"$options`"", "--port=$dbPort", '--bind-address=127.0.0.1', '--mysqlx-bind-address=127.0.0.1')
    }
    & $php $healthCheck
    if ($LASTEXITCODE -ne 0) { throw "MySQL port $dbPort is occupied but the configured studio database failed its health check." }
    if (-not (Test-LocalPort 80)) {
        $apache = Get-LaragonExecutable 'bin/apache/*/bin/httpd.exe'
        $apacheRoot = Split-Path -Parent (Split-Path -Parent $apache)
        & $apache -d $apacheRoot -t
        if ($LASTEXITCODE -ne 0) { throw 'Laragon Apache configuration check failed.' }
        Start-LocalService 'Apache' 80 $apache @('-d', "`"$apacheRoot`"")
    }
    try {
        $request = Invoke-WebRequest ($studioUrl + 'product-api.php?action=catalog') -UseBasicParsing -TimeoutSec 10
        $catalog = $request.Content | ConvertFrom-Json
        if (-not $catalog.features) { throw 'Studio catalogue missing.' }
    } catch { throw 'The web server on port 80 did not return the studio catalogue. Check the Laragon document root and application logs.' }
    $supervisor = Join-Path $studioRoot 'bin/worker-supervisor.ps1'
    foreach ($stopFile in @('supervisor.stop', 'suite.stop', 'worker.stop')) {
        if (Test-Path -LiteralPath (Join-Path $studioRoot ('storage/' + $stopFile))) {
            throw "The worker has an active $stopFile marker. Finish the stop or maintenance operation, then relaunch."
        }
    }
    $engineReady = Start-Process -FilePath $php -ArgumentList @("`"$healthCheck`"", '--worker') -WindowStyle Hidden -Wait -PassThru
    if ($engineReady.ExitCode -ne 0 -and -not $CheckOnly) {
        Start-Process -FilePath 'powershell.exe' -ArgumentList @('-NoProfile','-ExecutionPolicy','Bypass','-File',"`"$supervisor`"",'-PhpBinary',"`"$php`"") -WorkingDirectory $studioRoot -WindowStyle Hidden
        $deadline = (Get-Date).AddSeconds(90)
        do {
            Start-Sleep -Seconds 2
            $engineReady = Start-Process -FilePath $php -ArgumentList @("`"$healthCheck`"", '--worker') -WindowStyle Hidden -Wait -PassThru
        } while ($engineReady.ExitCode -ne 0 -and (Get-Date) -lt $deadline)
    }
    if ($engineReady.ExitCode -ne 0) { throw 'A studio worker is offline. See storage/logs for the cleanup and branding worker logs.' }
    $url = $studioUrl + 'app.php'
    Write-Output "Watermark Studio is ready at $url"
    if (-not $NoBrowser -and -not $CheckOnly) { Start-Process $url }
} finally {
    if ($owned) { $launchMutex.ReleaseMutex() }
    $launchMutex.Dispose()
}
