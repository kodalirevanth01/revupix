"""Bounded, advisory scan. A still shot or differing stream start is not a proven defect."""
import json
import re
import subprocess
import sys
import tempfile
import cv2
import numpy as np
from pathlib import Path

def inspect(ffmpeg, ffprobe, source):
    base=[ffprobe,'-v','error','-protocol_whitelist','file,pipe']
    probe=subprocess.run(base+['-show_streams','-show_format','-of','json',source],capture_output=True,text=True,timeout=45,check=True)
    data=json.loads(probe.stdout);streams=data.get('streams',[])
    video=next(s for s in streams if s.get('codec_type')=='video')
    audio=next((s for s in streams if s.get('codec_type')=='audio'),None)
    duration=float(data.get('format',{}).get('duration',0));scope=min(30,duration)
    frames=subprocess.run(base+['-read_intervals','%+30','-select_streams','v:0','-show_entries','frame=best_effort_timestamp_time','-of','json',source],capture_output=True,text=True,timeout=120)
    times=[float(f['best_effort_timestamp_time']) for f in json.loads(frames.stdout or '{}').get('frames',[]) if 'best_effort_timestamp_time' in f]
    gaps=[b-a for a,b in zip(times,times[1:])];positive=sorted(g for g in gaps if g>0)
    median=positive[len(positive)//2] if positive else 0
    uneven=sum(abs(g-median)>max(.003,median*.2) for g in gaps) if median else 0
    with tempfile.TemporaryFile(mode='w+b') as log:
        result=subprocess.run([ffmpeg,'-hide_banner','-nostdin','-v','info','-protocol_whitelist','file,pipe','-i',source,'-t',str(scope),'-map','0:v:0','-map','0:a:0?','-vf','freezedetect=n=-50dB:d=1','-f','null','-'],stdout=subprocess.DEVNULL,stderr=log,timeout=240)
        log.seek(0);text=log.read(2_000_000).decode('utf-8',errors='replace')
    errors=len(re.findall(r'error while decoding|invalid data|corrupt|missing picture|non.monoton',text+frames.stderr,re.I))
    freezes=len(re.findall(r'freeze_start:',text))
    offset=round((float(audio.get('start_time',0))-float(video.get('start_time',0)))*1000) if audio else 0
    # Detect repeated whole-frame luminance oscillation only in visually stable samples.
    cap=cv2.VideoCapture(source);lumas=[];shapes=[];previous=None
    fps=cap.get(cv2.CAP_PROP_FPS) or 25
    for _ in range(min(3600,int(min(30,duration)*fps))):
        ok,frame=cap.read()
        if not ok:break
        gray=cv2.cvtColor(cv2.resize(frame,(160,90)),cv2.COLOR_BGR2GRAY).astype(np.float32);mean=float(gray.mean());lumas.append(mean)
        shape=gray-mean
        if previous is not None:shapes.append(float(np.abs(shape-previous).mean()))
        previous=shape
    cap.release();diff=np.diff(lumas);flips=float(np.mean(diff[1:]*diff[:-1]<0)) if len(diff)>1 else 0
    flicker=bool(len(diff)>=12 and np.std(diff)/max(20,float(np.mean(lumas)))>.04 and flips>.65 and np.median(shapes)<4)
    findings=[]
    if errors or result.returncode:findings.append('Decode warnings found. Playback repair may skip damaged packets; missing detail cannot be recovered.')
    if uneven:findings.append('Uneven frame timing found. This can be normal variable-frame-rate footage; try playback repair if it stutters.')
    if freezes:findings.append('Possible still or frozen sections found. A still scene can be intentional; review the original before changing it.')
    if audio and abs(offset)>100:findings.append('Audio and picture start at different times. This may be intentional; preview before adjusting audio.')
    if flicker:findings.append('Repeated brightness flicker detected in a visually stable sample.')
    if not findings:findings.append('No timing or decode warnings found in the scanned section. Visual quality and lip sync still need your review.')
    audio_report = {'present': bool(audio), 'scope': 'First 30 seconds; levels are advisory.'}
    if audio:
        scan = subprocess.run([ffmpeg, '-hide_banner', '-nostdin', '-i', source, '-t', '30', '-vn', '-af', 'astats=metadata=0:reset=0', '-f', 'null', '-'], capture_output=True, text=True, timeout=90)
        import math
        for label, key in [('Peak level dB', 'peak_db'), ('RMS level dB', 'rms_db'), ('Noise floor dB', 'noise_floor_db')]:
            matches = re.findall(re.escape(label) + r':\s*(-?[0-9.]+|[-+]?inf|nan)', scan.stderr)
            if matches:
                value = float(matches[-1])
                audio_report[key] = value if math.isfinite(value) else None
        audio_report['possible_clipping'] = audio_report.get('peak_db') is not None and audio_report['peak_db'] >= -0.1
        if audio_report['possible_clipping']:
            findings.append('Audio approaches full scale. Output peaks will be limited; existing clipped detail cannot be recovered.')
    return {'checked_at':__import__('datetime').datetime.now(__import__('datetime').timezone.utc).isoformat(),'scan_seconds':round(scope,2),'full_scan':duration<=30,'frames_checked':len(times),'decode_warnings':errors,'decode_failed':bool(result.returncode),'uneven_intervals':uneven,'possible_freezes':freezes,'brightness_flicker':flicker,'has_audio':audio is not None,'audio_start_offset_ms':offset,'audio_levels':audio_report,'findings':findings,'scope':'First 30 seconds only. Does not automatically assess lip sync, blur, or motion reconstruction.'}

if __name__=='__main__':
    ffmpeg,ffprobe,source,target=sys.argv[1:]
    Path(target).write_text(json.dumps(inspect(ffmpeg,ffprobe,source)),encoding='utf-8')
