"""One-time download of local models and SVG/font dependencies. No user media is sent."""
from pathlib import Path
import sys, os, subprocess
root = Path(__file__).resolve().parents[1]
target = Path(sys.argv[1]).resolve() if len(sys.argv)>1 else root
subprocess.run([sys.executable, '-m', 'pip', 'install', '--target', str(target/'tools/premiumlib'), 'resvg-py==0.5.0', 'fonttools==4.61.1', 'opencv-python-headless==4.13.0.92', 'numpy==2.2.6', 'Pillow==10.4.0'], check=True)
sys.path.insert(0, str(target/'tools/pythonlib'))
os.environ['HF_HUB_OFFLINE']='0'
os.environ['HF_HUB_DISABLE_SYMLINKS_WARNING']='1'
from huggingface_hub import snapshot_download
snapshot_download('Systran/faster-whisper-medium', local_dir=str(target/'tools/whisper-medium'), allow_patterns=['model.bin','config.json','tokenizer.json','vocabulary.*','preprocessor_config.json'])
print('Premium local dependencies installed.')
