"""Build the distributable source archive, excluding credentials and user media."""
from pathlib import Path
import hashlib
import json
import sys
import zipfile

root = Path(__file__).resolve().parents[1]
output = Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else root.parent / 'WatermarkStudio-output/WatermarkStudio-v5.2-source.zip'
output.parent.mkdir(parents=True, exist_ok=True)
files = []
for directory in ['app', 'public', 'worker', 'database', 'samples']:
    files.extend(p for p in (root / directory).rglob('*') if p.is_file() and '__pycache__' not in p.parts)
for p in (root / 'bin').iterdir():
    if p.is_file() and not p.name.startswith(('cleanup-', 'cancel-', 'status-', 'deploy-')):
        files.append(p)
files.extend(root.glob('*.md'))
files.extend(root / name for name in ['index.php', '.htaccess', 'web.config', '.gitignore', 'start-worker.cmd', 'start-studio.ps1', 'config/example.php', 'config/hosting.example.php', 'storage/.htaccess'])
files.extend(p for p in (root / 'tests').iterdir() if p.suffix in {'.php', '.py'} and not p.name.startswith(('publish-', 'final-status-', 'repair-')))
for version in ['v5-results', 'v51-results', 'v52-results']:
    report = root / 'tests' / version / 'acceptance-report.json'
    if report.exists():
        files.append(report)

with zipfile.ZipFile(output, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
    for path in sorted(set(files)):
        relative = path.relative_to(root)
        assert relative.as_posix() not in {'config/local.php', 'config/auth.key'}
        archive.write(path, 'WatermarkStudio/' + relative.as_posix())
    for folder in ['uploads', 'exports', 'tmp', 'logs']:
        archive.writestr('WatermarkStudio/storage/' + folder + '/.keep', '')
    archive.writestr('WatermarkStudio/tools/.keep', '')
with zipfile.ZipFile(output) as archive:
    assert archive.testzip() is None
    names = set(archive.namelist())
    assert 'WatermarkStudio/config/local.php' not in names
    assert 'WatermarkStudio/config/auth.key' not in names
    assert 'WatermarkStudio/tests/v5-browser.json' not in names
    for name in ['index.php', 'web.config', '.htaccess', 'app/google-drive.php', 'public/assets/google-drive.js', 'public/google-drive-callback.php', 'config/hosting.example.php', 'public/user-guide.html']:
        assert 'WatermarkStudio/' + name in names
manifest = {'archive': output.name, 'files': len(names), 'bytes': output.stat().st_size, 'sha256': hashlib.sha256(output.read_bytes()).hexdigest(), 'private_configuration_included': False, 'uploaded_media_included': False}
output.with_suffix('.manifest.json').write_text(json.dumps(manifest, indent=2), encoding='utf-8')
print(json.dumps(manifest, indent=2))
