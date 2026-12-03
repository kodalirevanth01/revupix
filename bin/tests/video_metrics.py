import subprocess
import sys
import cv2
import numpy as np
sys.path.insert(0,str(__import__('pathlib').Path(__file__).resolve().parents[1]/'bin'))
from vision import steady_cleanup

mode,ffmpeg,path=sys.argv[1:]
if mode=='audio':
    raw=subprocess.run([ffmpeg,'-v','error','-i',path,'-vn','-ac','1','-ar','48000','-f','f32le','-'],capture_output=True,check=True).stdout
    samples=np.frombuffer(raw,dtype='<f4');nonzero=np.flatnonzero(np.abs(samples)>.01)
    print(float(nonzero[0]/48000) if len(nonzero) else -1)
elif mode=='brightness':
    cap=cv2.VideoCapture(path);values=[]
    while True:
        ok,frame=cap.read()
        if not ok:break
        values.append(float(cv2.cvtColor(frame,cv2.COLOR_BGR2GRAY).mean()))
    cap.release();print(float(np.std(values[5:-5])))
