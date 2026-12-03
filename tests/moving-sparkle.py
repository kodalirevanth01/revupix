"""Synthetic clips with known ground truth for automatic moving-watermark cleanup."""
import shutil
import sys
import tempfile
from pathlib import Path

import cv2
import numpy as np

sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'bin'))
from auto_detect import automatic_detection
from vision import sparkle, video
from visual_quality import check


def fixture(path, mode):
    size, width, height = 34, 480, 270
    alpha = sparkle(size)[:,:,None]/255
    writer=cv2.VideoWriter(str(path),cv2.VideoWriter_fourcc(*'MJPG'),25,(width,height))
    if not writer.isOpened():
        raise RuntimeError('Could not initialize the test video writer')
    for index in range(75):
        frame=np.full((height,width,3),(85,100,70),np.uint8)
        if mode!='absent':
            x=400-index if mode=='moving' else 400
            if mode=='jump' and index>=35:
                x=140
            if mode!='late' or index>=30:
                region=frame[208:208+size,x:x+size]
                region[:]=region*(1-alpha)+255*alpha
        writer.write(frame)
    writer.release()


def tested(ok,message):
    if not ok:
        raise AssertionError(message)
    print('PASS '+message,flush=True)


def confirm_render(output,original,plan):
    scan=check(str(original),str(output),'video',plan['areas'],True,plan['track'])
    tested(scan['status']=='clear' and scan['sample_count']==4,'Tracked cleanup passed the four sampled quality checks')
    cap=cv2.VideoCapture(str(output))
    try:
        for frame in (2,28,51,72):
            cap.set(cv2.CAP_PROP_POS_FRAMES,frame)
            ok,im=cap.read()
            tested(ok and float(im[220:230,411-frame:423-frame].max())<135,'Cleaned pixels follow the source at frame '+str(frame))
    finally:
        cap.release()


def main():
    cv2.setNumThreads(2)
    if len(sys.argv)>1 and sys.argv[1]=='--fixture':
        fixture(sys.argv[2],'moving')
        return
    if len(sys.argv)>1 and sys.argv[1]=='--verify':
        original, output = sys.argv[2:4]
        confirm_render(output,original,automatic_detection(original,'video'))
        return
    ffmpeg=sys.argv[1] if len(sys.argv)>1 else shutil.which('ffmpeg')
    if not ffmpeg:
        raise RuntimeError('Pass the FFmpeg executable as the first argument.')
    with tempfile.TemporaryDirectory() as folder:
        root=Path(folder)
        for mode in ('moving','fixed','absent','jump','late'):
            path=root/(mode+'.avi')
            fixture(path,mode)
            result=automatic_detection(str(path),'video',root)
            if mode=='moving':
                tested(result.get('method')=='moving_sparkle' and len(result['track']['points'])>=10,'Moving mark is tracked automatically from its first-frame corner')
                areas,track=result['areas'],result['track']
                # A fixed-position quality check misses the remaining mark after it moves.
                tested(check(str(path),str(path),'video',areas,True,track)['retry_recommended'],'Tracked QA flags an unchanged moving mark')
                output=root/'clean.mp4'
                video(str(path),str(output),{'ffmpeg':ffmpeg,'audio':'mute','areas':areas,'track':track,'progress':str(root/'progress.json'),'threads':2})
                confirm_render(output,path,result)
            elif mode=='fixed':
                tested(bool(result['areas']) and not result.get('track'),'Fixed mark retains the established static cleanup path')
            elif mode=='absent':
                tested(not result['areas'],'Unmarked video is left intact')
            elif mode=='jump':
                tested(not result['areas'],'Unverified abrupt relocation never becomes an automatic moving mask')
            else:
                tested(not result.get('track'),'A missing first-frame seed cannot trigger automatic tracking')


if __name__=='__main__':
    main()
