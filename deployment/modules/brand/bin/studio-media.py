"""Local QR generation and offline speech transcription. No user media leaves the PC."""
import sys, json, pathlib, os
sys.stdout.reconfigure(encoding='utf-8')
sys.stderr.reconfigure(encoding='utf-8')
ROOT = pathlib.Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / 'tools/pythonlib'))
os.environ['HF_HUB_OFFLINE'] = '1'
def main():
    request = json.loads(pathlib.Path(sys.argv[1]).read_text(encoding='utf-8'))
    if request['action'] == 'qr':
        import qrcode
        qr = qrcode.QRCode(error_correction=qrcode.constants.ERROR_CORRECT_M, box_size=12, border=4)
        qr.add_data(request['text']); qr.make(fit=True)
        qr.make_image().save(request['output'])
        print(json.dumps({'ok': True}))
    elif request['action'] == 'unpack':
        import zipfile, re
        result = {}; total = 0
        try:
            with zipfile.ZipFile(request['source']) as z:
                entries = z.infolist()
                if len(entries)>2001: raise ValueError('Too many backup files')
                for entry in entries:
                    name = entry.filename
                    if name != 'manifest.json' and not re.fullmatch(r'asset-[0-9]+\.(png|jpg|webp|gif|mp4|mov|webm|mkv|avi)', name): raise ValueError('Unexpected backup entry')
                    if name in result or entry.flag_bits & 1: raise ValueError('Duplicate or encrypted backup entry')
                    total += entry.file_size
                    if total > 3_800_000_000 or (name=='manifest.json' and entry.file_size>20_000_000): raise ValueError('Backup is too large')
                    path = pathlib.Path(request['directory']) / (request['prefix'] + name)
                    if path.exists(): raise ValueError('Restore target already exists')
                    result[name] = str(path)
                    with z.open(entry) as src, path.open('xb') as dst:
                        import shutil
                        shutil.copyfileobj(src,dst,1024*1024)
                if 'manifest.json' not in result: raise ValueError('Missing backup manifest')
            print(json.dumps({'files':result}))
        except Exception:
            for path in result.values(): pathlib.Path(path).unlink(missing_ok=True)
            raise
    else:
        from faster_whisper import WhisperModel
        size = request.get('model','tiny')
        if size not in ['tiny','small','medium']: raise ValueError('Unknown model')
        model = WhisperModel(str(ROOT/('tools/whisper-'+size)), device='cpu', compute_type='int8', cpu_threads=4, local_files_only=True)
        # Decode with the studio's pinned FFmpeg instead of PyAV's changing API.
        import subprocess, numpy as np
        decoded = subprocess.run([request['ffmpeg'],'-hide_banner','-loglevel','error','-i',request['source'],'-vn','-ac','1','-ar','16000','-f','s16le','pipe:1'],capture_output=True,check=True)
        waveform = np.frombuffer(decoded.stdout,dtype=np.int16).astype(np.float32)/32768.0
        segments, info = model.transcribe(waveform, beam_size=5 if size!='tiny' else 3, task=request.get('task','transcribe'), language=request.get('language') or None, vad_filter=True, condition_on_previous_text=False)
        cues = [{'start': round(s.start,3), 'end':round(s.end,3), 'text':s.text.strip(), 'confidence':round(float(s.avg_logprob),3), 'needs_review':s.avg_logprob < -0.6 or s.no_speech_prob > .5} for s in segments if s.text.strip()]
        print(json.dumps({'language':info.language, 'cues':cues},ensure_ascii=False))
if __name__ == '__main__': main()
