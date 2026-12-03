"""Build a clean root-level overwrite ZIP. Private files and nested project copies are excluded.
Usage: python3 bin/build-release.py --output /private/path/Revupix_Update.zip
Optional: --compare original.zip; --verify existing-release.zip.
"""
from __future__ import annotations
import argparse
import hashlib
import json
from pathlib import Path, PurePosixPath
import zipfile

ROOT = Path(__file__).resolve().parents[1]
RELEASE = '20261202.1'
PRIVATE_NAMES = {'local.php','app.key','auth.key','hosting-owner.php','hosting.php','.env','worker-heartbeat','suite-heartbeat','worker.pid'}
ROOT_FILES = {'.htaccess','.dockerignore','.env.example','.gitignore','compose.yaml','index.php','app.php','api.php','product-api.php','file.php','download.php','backup-download.php','start-watermark-remover.cmd','start-watermark-remover.ps1','start-worker.cmd'}
PUBLIC_FILES = {'.htaccess','.user.ini','api.php','app.php','backup-download.php','brand-logo.php','brand-theme.php','download.php','extension.php','file.php','index.php','privacy.php','product-api.php','site-layout.php','site.js','studio-shell.php','terms.php','upgrade.php','webhook.php','welcome.php'}
DEPLOYMENT_FILES = {'Dockerfile','Caddyfile','apache.conf','nginx.conf.example','php.ini','watermark-remover.service','.htaccess'}
REQUIRED_FILES = {'START_HERE_UPDATE_20261202.md','app/organizations.php','app/health.php','app/hosting-schema.php','app/ownership-v9.php','bin/migrate-workspaces.php','bin/check-workspaces.php','bin/build-release.py','database/schema.sql','public/app.php','public/upgrade.php','public/product-api.php','public/assets/site.js','public/assets/workspaces.js','public/assets/workspaces.css','public/assets/workspace-polish.css','public/assets/upgrade.css','public/brand/index.php','modules/brand/app/premium-teams.php','modules/brand/config/example.php','modules/brand/public/index.php','worker/suite.php','docs/UPDATE_GUIDE_20261202.html','docs/FEATURE_AUDIT.md','docs/VALIDATION_20261202.md','tests/workspaces.php','tests/workspaces-ui-vm.cjs','tests/operations-ui.cjs'}

def digest(data):
    return hashlib.sha256(data).hexdigest()

def safe_relative(name):
    p = PurePosixPath(name)
    if p.is_absolute() or not p.parts or '..' in p.parts or '\\' in name:
        return False
    if p.name in PRIVATE_NAMES or p.suffix in {'.key','.log','.cookie','.lock','.pid'}:
        return False
    if any(part in {'__pycache__','.git','secrets','tools','node_modules'} for part in p.parts):
        return False
    if 'storage' in p.parts and name not in {'storage/.htaccess','storage/.gitkeep'}:
        return False
    if len(p.parts)>2 and p.parts[0] in {'bin','config','database','deployment'}:
        return False
    if len(p.parts)>2 and p.parts[:2]==('tests','fixtures'):
        return False
    return True

def selected_files():
    selected = set()
    def add(p):
        if p.is_symlink():
            raise ValueError('Symlinks are not distributable: '+str(p.relative_to(ROOT)))
        if p.is_file() and safe_relative(p.relative_to(ROOT).as_posix()):
            selected.add(p)
    for name in ROOT_FILES:
        add(ROOT/name)
    for p in ROOT.glob('*.md'):
        add(p)
    for folder,suffixes in {'app':{'.php'},'bin':{'.php','.py','.ps1','.cmd'},'worker':{'.php'},'tests':{'.php','.cjs','.py'}}.items():
        for p in (ROOT/folder).iterdir():
            if p.suffix in suffixes and not (folder=='bin' and p.name in {'index.php','start-watermark-remover.cmd','start-watermark-remover.ps1','start-worker.cmd'}):
                add(p)
    for name in PUBLIC_FILES:
        add(ROOT/'public'/name)
    for name in DEPLOYMENT_FILES:
        add(ROOT/'deployment'/name)
    for name in {'bin/.htaccess','config/.htaccess','config/example.php','database/schema.sql','storage/.htaccess','storage/.gitkeep','modules/brand/config/example.php','public/downloads/watermark-remover-extension.zip'}:
        add(ROOT/name)
    for folder in {'public/assets','public/brand','extension','docs','modules/brand/app','modules/brand/bin','modules/brand/database','modules/brand/public','modules/brand/samples'}:
        for p in (ROOT/folder).rglob('*'):
            add(p)
    names = {p.relative_to(ROOT).as_posix() for p in selected}
    if REQUIRED_FILES-names:
        raise ValueError('Missing required release files: '+', '.join(sorted(REQUIRED_FILES-names)))
    return sorted(selected,key=lambda p:p.relative_to(ROOT).as_posix())

def verify_archive(path):
    with zipfile.ZipFile(path) as archive:
        names = archive.namelist()
        if len(names)!=len(set(names)):
            raise ValueError('Archive contains duplicate paths.')
        for name in names:
            if not safe_relative(name):
                raise ValueError('Private, runtime or invalid archive path: '+name)
        if REQUIRED_FILES-set(names):
            raise ValueError('Missing required release files.')
        if archive.testzip() is not None:
            raise ValueError('Archive CRC check failed.')
        manifest = json.loads(archive.read('BUILD_MANIFEST.json'))
        if set(manifest['files'])|{'BUILD_MANIFEST.json'}!=set(names):
            raise ValueError('Archive differs from its manifest.')
        for name,item in manifest['files'].items():
            data = archive.read(name)
            if len(data)!=item['bytes'] or digest(data)!=item['sha256']:
                raise ValueError('Manifest mismatch: '+name)
        for name in names:
            if name.startswith('modules/brand/public/assets/'):
                served = name.replace('modules/brand/public/assets/','public/brand/assets/',1)
                if archive.read(name)!=archive.read(served):
                    raise ValueError('Embedded editor asset mismatch: '+name)
    return {'archive':str(path),'entries':len(names),'bytes':path.stat().st_size,'sha256':digest(path.read_bytes()),'release':manifest['release']}

def build(output,compare=None):
    source = selected_files()
    old = {}
    if compare:
        with zipfile.ZipFile(compare) as original:
            old_names = set(original.namelist())
            for p in source:
                name = p.relative_to(ROOT).as_posix()
                if name in old_names:
                    old[name] = digest(original.read(name))
    payload = {p.relative_to(ROOT).as_posix():p.read_bytes() for p in source}
    manifest = {
        'release':RELEASE,'release_date':'2026-12-02',
        'layout':'Extract contents into the existing application root; no extra parent folder.',
        'preserve':['Existing database','config/local.php','config/app.key','config/hosting-owner.php','config/hosting.php','modules/brand/config/auth.key','storage/**','modules/brand/storage/**'],
        'verification_boundary':'Source and Node checks; PHP, MySQL, real browsers and external services require host validation.',
        'files':{name:{'bytes':len(data),'sha256':digest(data)} for name,data in payload.items()},
    }
    if compare:
        manifest['changes_from_supplied_archive'] = {
            'added':[name for name in payload if name not in old],
            'modified':[name for name,data in payload.items() if name in old and digest(data)!=old[name]],
            'unchanged':sum(name in old and digest(data)==old[name] for name,data in payload.items()),
        }
    payload['BUILD_MANIFEST.json'] = (json.dumps(manifest,indent=2,ensure_ascii=False)+'\n').encode()
    output = output.resolve()
    if ROOT==output or ROOT in output.parents:
        raise ValueError('Write the archive outside the application directory, in a private build location.')
    output.parent.mkdir(parents=True,exist_ok=True)
    with zipfile.ZipFile(output,'w',zipfile.ZIP_DEFLATED,compresslevel=9) as archive:
        for name,data in payload.items():
            entry = zipfile.ZipInfo(name,(2026,12,2,0,0,0))
            entry.compress_type = zipfile.ZIP_DEFLATED
            entry.external_attr = 0o100644<<16
            archive.writestr(entry,data)
    result = verify_archive(output)
    output.with_suffix('.sha256').write_text(result['sha256']+'  '+output.name+'\n',encoding='utf-8')
    return result

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--output',type=Path,default=ROOT.parent/'Revupix_Complete_Update_20261202.zip')
    parser.add_argument('--compare',type=Path)
    parser.add_argument('--verify',type=Path)
    args = parser.parse_args()
    result = verify_archive(args.verify.resolve()) if args.verify else build(args.output,args.compare)
    print(json.dumps(result,indent=2))

if __name__=='__main__':
    main()
