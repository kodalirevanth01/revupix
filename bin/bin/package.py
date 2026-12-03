"""Create distributable packages without private configuration or runtime data."""
from pathlib import Path
import zipfile
root=Path(__file__).resolve().parents[1]
destination=root/'public'/'downloads';destination.mkdir(parents=True,exist_ok=True)
with zipfile.ZipFile(destination/'watermark-remover-extension.zip','w',zipfile.ZIP_DEFLATED) as z:
    for p in (root/'extension').rglob('*'):
        if p.is_file():z.write(p,p.relative_to(root/'extension'))
output=root.parent/'watermark-studio-v8-hosting.zip'
with zipfile.ZipFile(output,'w',zipfile.ZIP_DEFLATED) as z:
    for p in root.rglob('*'):
        rel=p.relative_to(root);parts=rel.parts
        if not p.is_file() or '__pycache__' in parts or parts[0] in ('secrets','.git') or p.name=='.env' or p.name.startswith('qa-'):continue
        if 'tools' in parts:continue
        if 'storage' in parts and parts[0]!='storage':continue
        if p.name in ('auth.key','app.key','local.php'):continue
        if rel.match('config/revupix-owner-*.php'):continue
        if parts[0]=='storage' and rel.as_posix() not in ('storage/.htaccess','storage/.gitkeep'):continue
        if rel.as_posix() in ('config/local.php','config/app.key') or (len(parts)>1 and parts[:2]==('tests','fixtures')):continue
        z.write(p,Path('watermark-remover')/rel)
with zipfile.ZipFile(output) as z:
    assert not any(n.endswith(('config/local.php','config/app.key','.cookie')) or '/storage/uploads/' in n for n in z.namelist())
print('Extension: '+str(destination/'watermark-remover-extension.zip'))
print('Source: '+str(output))
