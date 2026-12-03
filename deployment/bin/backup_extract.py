"""Validate and extract only files produced by Watermark Remover backups."""
import json
import re
import shutil
import stat
import sys
import zipfile
from pathlib import Path

archive,target=Path(sys.argv[1]),Path(sys.argv[2]).resolve()
with zipfile.ZipFile(archive) as z:
    members=z.infolist()
    if len(members)>200000 or sum(i.file_size for i in members)>200*1024**3:
        raise ValueError('Backup exceeds restore limits')
    if shutil.disk_usage(target).free < sum(i.file_size for i in members)*2+512*1024**2:
        raise ValueError('Not enough free disk space for safe restore')
    seen=set()
    for member in members:
        name=member.filename
        if name in seen:raise ValueError('Duplicate backup entry')
        seen.add(name)
        if name not in ('database.json','app.key','brand.key') and not re.fullmatch(r'brand/(uploads|exports)/[a-zA-Z0-9_.-]+',name) and not re.fullmatch(r'media/(uploads|outputs|thumbs|previews)/[a-f0-9]{32}\.(media|mp4|png|jpg|cleaned\.jpg)',name):
            raise ValueError('Unsafe backup path')
        if stat.S_ISLNK(member.external_attr>>16):raise ValueError('Links are not allowed')
        if member.file_size>max(1024**2,member.compress_size*250):raise ValueError('Suspicious compression ratio')
        dest=(target/name).resolve()
        if not dest.is_relative_to(target):raise ValueError('Unsafe extraction path')
        dest.parent.mkdir(parents=True,exist_ok=True)
        with z.open(member) as source,dest.open('wb') as output:shutil.copyfileobj(source,output)
    if 'database.json' not in seen or 'app.key' not in seen:raise ValueError('Incomplete backup')
