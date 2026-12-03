param([string]$Laragon = 'C:\laragon')

# A private Python 3.12 environment also matches the bundled captioning tools.
$ErrorActionPreference = 'Stop'
$bin = Join-Path $Laragon 'bin'
$runtime = Join-Path $bin 'watermark-studio-python'
$python = Join-Path $runtime 'Scripts\python.exe'
if (!(Test-Path -LiteralPath $python)) {
    $bootstrap = Get-ChildItem -Path (Join-Path $bin 'python\*\python.exe') -File |
        Select-Object -First 1 -ExpandProperty FullName
    if (!$bootstrap) { throw 'Install Python in Laragon before running this setup.' }
    $helper = Join-Path $bin 'watermark-runtime'
    $uv = Join-Path $helper 'Scripts\uv.exe'
    if (!(Test-Path -LiteralPath $uv)) {
        & $bootstrap -m venv $helper
        if ($LASTEXITCODE) { throw 'Could not create the Python installer environment.' }
        & (Join-Path $helper 'Scripts\python.exe') -m pip install --index-url https://pypi.org/simple --only-binary=:all: uv
        if ($LASTEXITCODE) { throw 'Could not install uv from PyPI.' }
    }
    $managed = Join-Path $bin 'watermark-python'
    & $uv python install 3.12 --install-dir $managed --no-bin
    if ($LASTEXITCODE) { throw 'Could not download managed Python 3.12.' }
    $base = Get-ChildItem -Path (Join-Path $managed 'cpython-3.12.*-windows-x86_64-none\python.exe') -File |
        Sort-Object LastWriteTime -Descending | Select-Object -First 1 -ExpandProperty FullName
    if (!$base) { throw 'Could not locate managed 64-bit Python 3.12.' }
    & $base -m venv $runtime
    if ($LASTEXITCODE) { throw 'Could not create media environment.' }
}

& $python -c 'import sys,cv2,numpy,PIL,qrcode,fontTools,resvg_py; assert sys.version_info[:2]==(3,12)'
if ($LASTEXITCODE) {
    & $python -m pip install --index-url https://pypi.org/simple --only-binary=:all: numpy==2.2.6 opencv-python-headless==4.12.0.88 pillow==13.0.0 qrcode==8.2 fonttools==4.69.1 resvg-py==0.5.0
    if ($LASTEXITCODE) { throw 'Media dependency installation failed.' }
}
& $python -c 'import sys,cv2,numpy,PIL,qrcode,fontTools,resvg_py; assert sys.version_info[:2]==(3,12); print("Media runtime ready:",sys.executable)'
if ($LASTEXITCODE) { throw 'Media runtime verification failed.' }
Write-Output "Set python in config/local.php to $python and restart the worker."
