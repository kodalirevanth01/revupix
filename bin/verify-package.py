"""Validate the unified distributable and write its checksum."""
from pathlib import Path
import hashlib, zipfile
root=Path(__file__).resolve().parents[1]
path=root.parent/'watermark-studio-v8-hosting.zip'
with zipfile.ZipFile(path) as archive:
    names=archive.namelist()
    for name in names:
        rel=Path(name);parts=rel.parts
        assert rel.name not in {'local.php','app.key','auth.key','.env'},name
        assert not rel.name.endswith(('.cookie','.log')),name
        if rel.name.endswith(('.mp4','.mov')): assert name in {'watermark-remover/modules/brand/samples/alpine-motion.mp4','watermark-remover/modules/brand/samples/watermarked-video.mp4'},name
        assert '/modules/brand/storage/' not in name and '/tools/' not in name,name
        if '/storage/' in name: assert name.endswith(('storage/.htaccess','storage/.gitkeep')),name
    for required in ['worker/suite.php','app/suite.php','app/features.php','app/unified-db.php','bin/migrate-v7.php','bin/import-studio.php','modules/brand/config/example.php','modules/brand/database/full_install.sql','public/brand/index.php','public/assets/product-site.css','public/assets/studio-landscape.png','PRODUCT_V71.md','PRODUCT_V8.md','UNIFIED_V7.md','bin/migrate-v8.php','public/assets/v8.js','app/policy-v8.php','app/workflows-v8.php']:
        assert 'watermark-remover/'+required in names,required
    assert archive.testzip() is None,'Archive checksum failure'
digest=hashlib.sha256(path.read_bytes()).hexdigest()
path.with_suffix('.sha256').write_text(digest+'  '+path.name+'\n',encoding='utf-8')
print(f'PASS {len(names)} archive entries; no runtime media, credentials, keys or platform binaries.')
print(f'PASS required unified runtime files; archive integrity; SHA-256 {digest}')
