"""Verify a December workspace release; optionally pass its ZIP path."""
from pathlib import Path
import json
import runpy
import sys
root = Path(__file__).resolve().parents[1]
builder = runpy.run_path(str(root/'bin/build-release.py'))
archive = Path(sys.argv[1]) if len(sys.argv)>1 else root.parent/'Revupix_Complete_Update_20261202.zip'
print(json.dumps(builder['verify_archive'](archive.resolve()),indent=2))
