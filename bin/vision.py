"""Watermark detection, tracking and reconstruction. Runs entirely on the app server."""
import argparse
import json
import math
import os
import time as clock
import subprocess
import sys
from pathlib import Path
from functools import lru_cache
import cv2
import numpy as np

cv2.setNumThreads(4)

def read_image(path):
    img = cv2.imdecode(np.fromfile(path, dtype=np.uint8), cv2.IMREAD_UNCHANGED)
    if img is None:
        raise ValueError('Cannot decode image')
    if img.dtype != np.uint8:
        raise ValueError('Use 8-bit SDR images for predictable cleanup')
    return img

def rect(area, width, height):
    x = max(0, min(width-2, int(area['x']*width)))
    y = max(0, min(height-2, int(area['y']*height)))
    return x, y, max(2, min(width-x, math.ceil(area['w']*width))), max(2, min(height-y, math.ceil(area['h']*height)))

def sparkle(size):
    out = np.zeros((size,size),np.uint8)
    t = np.linspace(0,2*np.pi,200)
    a=(size-5)/2
    points=np.column_stack((size/2+a*np.cos(t)**3,size/2+a*np.sin(t)**3)).astype(np.int32)
    cv2.fillPoly(out,[points],255)
    return cv2.GaussianBlur(out,(3,3),.6)

def detect(image, corners_only=False):
    if image.ndim==2: image=cv2.cvtColor(image,cv2.COLOR_GRAY2BGR)
    h,w=image.shape[:2];scale=min(1,1000/max(w,h))
    gray=cv2.cvtColor(cv2.resize(image[:,:,:3],(round(w*scale),round(h*scale))),cv2.COLOR_BGR2GRAY)
    hh,ww=gray.shape;best=None
    regions=[(int(ww*.52),int(hh*.55),ww,hh),(0,int(hh*.55),int(ww*.48),hh),(int(ww*.52),0,ww,int(hh*.45)),(0,0,int(ww*.48),int(hh*.45))]
    if corners_only:regions=[(int(ww*.72),int(hh*.72),ww,hh),(0,int(hh*.72),int(ww*.28),hh),(int(ww*.72),0,ww,int(hh*.28)),(0,0,int(ww*.28),int(hh*.28))]
    for size in range(max(12,int(min(ww,hh)*.025)),max(16,int(min(ww,hh)*.13)),2):
        templ=sparkle(size)
        for x0,y0,x1,y1 in regions:
            roi=gray[y0:y1,x0:x1]
            if min(roi.shape)<size:continue
            score=cv2.matchTemplate(roi,templ,cv2.TM_CCOEFF_NORMED)
            _,confidence,_,position=cv2.minMaxLoc(score)
            if best is None or confidence>best[0]:best=(confidence,x0+position[0],y0+position[1],size)
    if best is None or best[0]<.48:
        return {'areas':[], 'confidence':round(best[0],3) if best else 0, 'message':'No confident sparkle match. Draw the watermark area manually.'}
    confidence,x,y,size=best;pad=max(2,int(size*.08))
    x0=max(0,x-pad);y0=max(0,y-pad);x1=min(ww,x+size+pad);y1=min(hh,y+size+pad)
    return {'areas':[{'x':x0/ww,'y':y0/hh,'w':(x1-x0)/ww,'h':(y1-y0)/hh,'start':0,'end':0}], 'confidence':round(confidence,3),'message':'Suggested sparkle location. Review the rectangle before processing.'}

@lru_cache(maxsize=2)
def sparkle_geometry(width,height,left,top,rw,rh):
    """Cache each ray's two background samples for a fixed watermark."""
    mask=np.zeros((height,width),np.uint8)
    cx,cy=left+(rw-1)//2,top+(rh-1)//2
    vertices=np.array([[left,cy],[cx,top],[left+rw-1,cy],[cx,top+rh-1]],np.int32)
    cv2.fillConvexPoly(mask,vertices,255)
    mask=cv2.dilate(mask,np.ones((3,3),np.uint8))
    yy,xx=np.nonzero(mask)
    rays=[]
    # At the image boundary, or for a very large region, use regular inpainting.
    if (max(rw,rh)>192 or min(left,top,width-left-rw,height-top-rh)<4):
        return mask,yy,xx,rays
    for dx,dy in [(1,0),(0,1),(1,1),(1,-1),(2,1),(1,2),(-2,1),(-1,2),(3,1),(3,-1),(1,3),(-1,3)]:
        endpoints=[]
        for direction in (1,-1):
            x,y=xx.copy(),yy.copy()
            steps=np.zeros(len(x),np.float32)
            active=np.arange(len(x))
            while active.size:
                x[active]+=dx*direction
                y[active]+=dy*direction
                steps[active]+=1
                active=active[mask[y[active],x[active]]!=0]
            endpoints.append((y,x,steps))
        (ay,ax,da),(by,bx,db)=endpoints
        span=da+db
        rays.append((ay,ax,by,bx,(da/span)[:,None],(span*np.hypot(dx,dy)).astype(np.float32)**-1.35))
    return mask,yy,xx,rays

def fill_sparkle(roi,yy,xx,rays):
    # Similar background colors on opposite sides of a hole give stronger
    # evidence for a continuous edge than unrelated colors do.
    accum=np.zeros((len(xx),3),np.float32);weights=np.zeros(len(xx),np.float32)
    for ay,ax,by,bx,ratio,distance_weight in rays:
        left=roi[ay,ax].astype(np.float32);right=roi[by,bx].astype(np.float32)
        difference=right-left
        weight=distance_weight/(7+np.abs(difference).mean(axis=1))**2.4
        accum+=(left+difference*ratio)*weight[:,None]
        weights+=weight
    result=roi.copy()
    result[yy,xx]=np.rint(accum/weights[:,None]).clip(0,255).astype(np.uint8)
    return result

def cleanup(image, areas, mode='enhanced', time=0):
    out=image.copy();h,w=out.shape[:2]
    for area in areas:
        if time<float(area.get('start',0)) or (float(area.get('end',0)) and time>float(area['end'])):continue
        x,y,rw,rh=rect(area,w,h);pad=max(12,min(80,max(rw,rh)//2))
        x0,y0=max(0,x-pad),max(0,y-pad);x1,y1=min(w,x+rw+pad),min(h,y+rh+pad)
        roi=out[y0:y1,x0:x1];mask=np.zeros(roi.shape[:2],np.uint8);rays=[]
        if area.get('shape')=='sparkle':
            # Keep the corners of the detected box. A diamond encloses the
            # four curved rays plus antialiasing without erasing those pixels.
            mask,yy,xx,rays=sparkle_geometry(x1-x0,y1-y0,x-x0,y-y0,rw,rh)
        else:
            mask[y-y0:y-y0+rh,x-x0:x-x0+rw]=255
        method=cv2.INPAINT_NS if mode=='enhanced' else cv2.INPAINT_TELEA
        if rays and mode=='enhanced' and roi.ndim==3 and roi.shape[2]==3:
            result=fill_sparkle(roi,yy,xx,rays)
        elif roi.ndim==3 and roi.shape[2]==4:
            result=np.dstack((cv2.inpaint(roi[:,:,:3],mask,4,method),cv2.inpaint(roi[:,:,3],mask,4,method)))
        else:result=cv2.inpaint(roi,mask,4,method)
        out[y0:y1,x0:x1]=result
    return out

def track(source, areas, destination, progress):
    cap=cv2.VideoCapture(source)
    if not cap.isOpened():raise ValueError('Cannot open video for tracking')
    fps=cap.get(cv2.CAP_PROP_FPS) or 25;count=int(cap.get(cv2.CAP_PROP_FRAME_COUNT));ok,first=cap.read()
    if not ok:raise ValueError('Cannot read first frame')
    h,w=first.shape[:2];scale=min(1,960/max(w,h));gray=cv2.cvtColor(cv2.resize(first,(round(w*scale),round(h*scale))),cv2.COLOR_BGR2GRAY)
    hh,ww=gray.shape;templates=[];positions=[];lost=[0]*len(areas)
    for a in areas:
        x,y,rw,rh=rect(a,ww,hh);templates.append(gray[y:y+rh,x:x+rw].copy());positions.append((x,y,rw,rh))
    step=max(1,round(fps/5));frame_no=0;points=[];minimum=1.0
    while True:
        if frame_no==0:frame=first
        else:
            ok,frame=cap.read()
            if not ok:break
        if frame_no%step==0:
            current=cv2.cvtColor(cv2.resize(frame,(ww,hh)),cv2.COLOR_BGR2GRAY);tracked=[]
            for i,(a,template) in enumerate(zip(areas,templates)):
                x,y,rw,rh=positions[i];radius=max(32,int(max(ww,hh)*.15));x0=max(0,x-radius);y0=max(0,y-radius);x1=min(ww,x+rw+radius);y1=min(hh,y+rh+radius)
                scores=cv2.matchTemplate(current[y0:y1,x0:x1],template,cv2.TM_CCOEFF_NORMED);_,score,_,p=cv2.minMaxLoc(scores)
                if score<.45:
                    lost[i]+=1
                    if lost[i]>5:raise ValueError('Tracking lost the watermark. Select a tighter area or use fixed-position cleanup.')
                else:lost[i]=0;x,y=x0+p[0],y0+p[1]
                minimum=min(minimum,float(score));positions[i]=(x,y,rw,rh);tracked.append(dict(a,x=x/ww,y=y/hh,w=rw/ww,h=rh/hh))
            points.append({'time':round(frame_no/fps,3),'areas':tracked})
            if len(points)>110000:raise ValueError('Tracking limit reached; split this long clip into shorter videos.')
            Path(progress).write_text(str(min(99,int(frame_no/max(1,count)*100))))
        frame_no+=1
    cap.release();Path(destination).write_text(json.dumps({'points':points,'minimum_confidence':round(minimum,3),'sample_fps':5}),encoding='utf-8')

def interpolated(points,t,fallback):
    if not points:return fallback
    # Sampled positions use linear interpolation between consecutive tracking samples.
    index=min(len(points)-1,max(0,int(t*5)))
    while index>0 and points[index]['time']>t:index-=1
    while index<len(points)-1 and points[index+1]['time']<=t:index+=1
    a=points[index];b=points[min(index+1,len(points)-1)];ratio=max(0,min(1,(t-a['time'])/max(.001,b['time']-a['time'])))
    return [dict(left,**{k:left[k]+(right[k]-left[k])*ratio for k in ('x','y','w','h')})for left,right in zip(a['areas'],b['areas'])]

def steady_cleanup(clean,source,previous,previous_source,areas,time,previous_areas=None):
    # Blend only cleaned regions in nearly static scenes; reset on cuts and motion.
    delta=cv2.absdiff(source,previous_source)
    if float(delta.mean())>18:return clean
    h,w=source.shape[:2]
    for area in areas:
        if time<float(area.get('start',0)) or (area.get('end',0) and time>float(area['end'])):continue
        if time<=float(area.get('start',0))+.1:continue
        x,y,rw,rh=rect(area,w,h)
        if previous_areas is not None and not any(rect(a,w,h)==(x,y,rw,rh) for a in previous_areas):continue
        pad=12
        neighborhood=delta[max(0,y-pad):min(h,y+rh+pad),max(0,x-pad):min(w,x+rw+pad)]
        if float(neighborhood.mean())<8:
            patch=clean[y:y+rh,x:x+rw]
            blended=cv2.addWeighted(patch,.75,previous[y:y+rh,x:x+rw],.25,0)
            if area.get('shape')=='sparkle':
                yy,xx=np.ogrid[:rh,:rw]
                inside=np.abs(2*xx-rw+1)/rw+np.abs(2*yy-rh+1)/rh<=1
                patch[inside]=blended[inside]
            else:
                patch[:]=blended
    return clean

def publish_frame(frame,config,number,total,time):
    live=config.get('live')
    if live:
        h,w=frame.shape[:2];scale=min(1,640/max(h,w));small=cv2.resize(frame,(max(1,round(w*scale)),max(1,round(h*scale))))
        ok,encoded=cv2.imencode('.jpg',small,[cv2.IMWRITE_JPEG_QUALITY,76])
        if ok:
            temp=live+'.tmp';encoded.tofile(temp)
            try:os.replace(temp,live)
            except PermissionError:Path(temp).unlink(missing_ok=True)
    progress=Path(config['progress']);temp=progress.with_suffix('.writing')
    temp.write_text(json.dumps({'stage':'cleaning','frame':number,'total':total,'time':round(time,3),'live':bool(live)}),encoding='utf-8')
    try:os.replace(temp,progress)
    except PermissionError:temp.unlink(missing_ok=True)

def blank_dropout(frame):
    """Return True for a nearly uniform black or white decoded frame."""
    small=cv2.resize(frame,(32,18),interpolation=cv2.INTER_AREA)
    return bool(np.max(small)<=9 or np.min(small)>=246)

def restore_dropout(previous, following, blank):
    """Fill a single blank only when both adjacent pictures agree closely."""
    if previous is None or following is None:
        return blank
    def thumbnail(frame):
        return cv2.resize(frame,(64,36),interpolation=cv2.INTER_AREA)
    left,right,missing=map(thumbnail,(previous,following,blank))
    change=cv2.absdiff(left,right)
    if (float(change.mean())>3 or np.percentile(change,95)>12
            or float(cv2.absdiff(left,missing).mean())<40):
        return blank
    return cv2.addWeighted(previous,.5,following,.5,0)

def video(source,target,config):
    cap=cv2.VideoCapture(source)
    if not cap.isOpened():raise ValueError('Cannot decode video')
    fps=cap.get(cv2.CAP_PROP_FPS) or 25;start=float(config.get('start',0));duration=float(config.get('duration',0));cap.set(cv2.CAP_PROP_POS_MSEC,start*1000)
    ok,frame=cap.read()
    if not ok:raise ValueError('Cannot read selected time range')
    h,w=frame.shape[:2];target_height=int(config.get('height',0));out_h=min(h,target_height) if target_height else h;out_w=round(w*out_h/h);out_h+=out_h%2;out_w+=out_w%2
    total=int(cap.get(cv2.CAP_PROP_FRAME_COUNT))
    audio=config.get('audio','aac');cmd=[config['ffmpeg'],'-hide_banner','-loglevel','error','-y','-f','rawvideo','-pix_fmt','bgr24','-s',f'{out_w}x{out_h}','-r',str(fps),'-i','pipe:0']
    if audio!='mute':
        cmd+=['-ss',str(start)]
        # Bound the audio input independently. Output -shortest can discard
        # the final video frames when the source's audio stream ends early.
        audio_duration=duration or max(0,total/fps-start)
        if audio_duration>0:cmd+=['-t',str(audio_duration)]
        cmd+=['-protocol_whitelist','file,pipe','-i',source]
    cmd+=['-map','0:v:0','-c:v','libx264','-preset','medium','-crf',str(config.get('crf',18)),'-pix_fmt','yuv420p','-threads',str(max(1,min(16,int(config.get('threads',4)))))]
    if audio!='mute':cmd+=['-map','1:a:0?','-c:a','copy' if audio=='copy' else 'aac']+([] if audio=='copy' else ['-b:a','192k'])
    cmd+=['-movflags','+faststart',target]
    proc=subprocess.Popen(cmd,stdin=subprocess.PIPE);previous=None;previous_source=None;previous_areas=[];last_publish=0;frames=0;track_points=config.get('track',{}).get('points',[])
    repair_dropouts=bool(config.get('repair_dropouts'));restored=0;preceding_original=None
    try:
        while ok and (not duration or frames/fps<duration):
            next_ok,following=cap.read();original=frame
            if repair_dropouts and blank_dropout(frame):
                frame=restore_dropout(preceding_original,following if next_ok else None,original)
                if frame is not original:restored+=1
            t=start+frames/fps;areas=interpolated(track_points,t,config['areas']);clean=cleanup(frame,areas,config.get('mode','enhanced'),t)
            if config.get('stabilize_cleanup') and previous is not None:
                clean=steady_cleanup(clean,frame,previous,previous_source,areas,t,previous_areas)
            if config.get('stabilize_cleanup'):
                previous=clean;previous_source=frame;previous_areas=areas
            if (clean.shape[1],clean.shape[0])!=(out_w,out_h):clean=cv2.resize(clean,(out_w,out_h),interpolation=cv2.INTER_AREA)
            proc.stdin.write(clean.tobytes());frames+=1
            if frames==1 or clock.monotonic()-last_publish>=.4:
                last_publish=clock.monotonic();publish_frame(clean,config,frames,int(duration*fps) if duration else total,t)

            preceding_original=original;ok,frame=next_ok,following
        publish_frame(clean,config,frames,int(duration*fps) if duration else total,start+frames/fps)
        proc.stdin.close()
        if proc.wait()!=0:raise RuntimeError('Video encoder failed')
        if config.get('repair_report'):
            Path(config['repair_report']).write_text(json.dumps({'blank_frames_restored':restored}),encoding='utf-8')
    except BaseException:
        proc.kill();proc.wait();raise
    finally:cap.release()

def main():
    parser=argparse.ArgumentParser();parser.add_argument('operation',choices=['detect','track','image','video']);parser.add_argument('source');parser.add_argument('target');parser.add_argument('config');args=parser.parse_args();config=json.loads(Path(args.config).read_text(encoding='utf-8'));cv2.setNumThreads(max(1,min(16,int(config.get('threads',4)))))
    if args.operation=='detect':Path(args.target).write_text(json.dumps(detect(read_image(args.source))),encoding='utf-8')
    elif args.operation=='track':track(args.source,config['areas'],args.target,config['progress'])
    elif args.operation=='image':
        result=cleanup(read_image(args.source),config['areas'],config.get('mode','standard'))
        height=int(config.get('height',0))
        if height and result.shape[0]>height:result=cv2.resize(result,(round(result.shape[1]*height/result.shape[0]),height),interpolation=cv2.INTER_AREA)
        ok,encoded=cv2.imencode('.png',result)
        if not ok:raise ValueError('Could not encode image')
        encoded.tofile(args.target)
    else:video(args.source,args.target,config)

if __name__=='__main__':main()
