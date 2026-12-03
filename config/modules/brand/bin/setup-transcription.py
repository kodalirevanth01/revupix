"""Download the multilingual tiny speech model once. All later processing is offline."""
from pathlib import Path
import sys, os
root=Path(__file__).resolve().parents[1]
sys.path.insert(0,str(root/'tools/pythonlib'))
os.environ['HF_HUB_OFFLINE']='0'
os.environ['HF_HUB_DISABLE_SYMLINKS_WARNING']='1'
from huggingface_hub import snapshot_download
from faster_whisper import WhisperModel
for size in ['tiny','small']:
    snapshot_download('Systran/faster-whisper-'+size,local_dir=str(root/('tools/whisper-'+size)),allow_patterns=['model.bin','config.json','tokenizer.json','vocabulary.*','preprocessor_config.json'])
    model=WhisperModel(str(root/('tools/whisper-'+size)),device='cpu',compute_type='int8',cpu_threads=4,local_files_only=True)
    print('Offline '+size+' transcription model loaded successfully.')
    del model
