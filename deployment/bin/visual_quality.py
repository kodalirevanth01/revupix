"""Conservative sampled visual checks; these are signals, not a quality guarantee."""
import json
import sys
from pathlib import Path
import cv2
import numpy as np
from auto_detect import score_location
from vision import interpolated, read_image

def frames(path, kind):
    if kind == 'image':
        return [(0.,read_image(path)[:, :, :3])]
    cap = cv2.VideoCapture(path)
    try:
        count = int(cap.get(cv2.CAP_PROP_FRAME_COUNT))
        fps = cap.get(cv2.CAP_PROP_FPS) or 25
        result = []
        for n in sorted(set(int(max(0, count-1)*p) for p in (0, .25, .5, .75))):
            cap.set(cv2.CAP_PROP_POS_FRAMES, n)
            ok, frame = cap.read()
            if ok:
                result.append((n/fps,frame))
        return result
    finally:
        cap.release()

def check(source, output, kind, areas, supported=False, track=None):
    before, after = frames(source, kind), frames(output, kind)
    metrics = []
    for (time,original), (_,cleaned) in zip(before, after):
        h, w = original.shape[:2]
        scale = min(1, 960/max(h, w))
        size = (round(w*scale), round(h*scale))
        a, b = cv2.resize(original, size), cv2.resize(cleaned, size)
        h, w = a.shape[:2]
        mask = np.ones((h, w), dtype=bool)
        residual, seam = 0., 0.
        for area in interpolated((track or {}).get('points',[]),time,areas):
            x, y, rw, rh = [round(area[k]*dim) for k, dim in [('x',w),('y',h),('w',w),('h',h)]]
            x2, y2 = min(w, x+rw), min(h, y+rh)
            mask[max(0,y-4):min(h,y2+4),max(0,x-4):min(w,x2+4)] = False
            if supported:
                initial, remaining = score_location(original, area), score_location(cleaned, area)
                if initial >= .65 and remaining >= .65 and remaining >= initial*.8:
                    residual = max(residual, remaining)
            # A new hard rectangle edge is suspicious only when substantially
            # stronger than the same boundary in the original picture.
            if x>0 and y>0 and x2<w and y2<h and rw>2 and rh>2:
                def edge(im):
                    im=im.astype(np.float32)
                    return float(np.mean([np.abs(im[y:y2,x]-im[y:y2,x-1]).mean(),np.abs(im[y:y2,x2]-im[y:y2,x2-1]).mean(),np.abs(im[y,x:x2]-im[y-1,x:x2]).mean(),np.abs(im[y2,x:x2]-im[y2-1,x:x2]).mean()]))
                seam=max(seam,edge(b)-edge(a))
        mse=float(np.mean((a.astype(np.float32)[mask]-b.astype(np.float32)[mask])**2)) if mask.any() else 0
        metrics.append({'outside_psnr': round(10*np.log10(255**2/max(mse,.0001)),2), 'residual_score':round(residual,3),'new_boundary_contrast':round(seam,2)})
    if not metrics:
        return {'status':'not_assessed','issues':['Visual sample frames could not be read.'],'sample_count':0,'retry_recommended':False}
    required=1 if kind=='image' else min(2,len(metrics))
    residual=sum(m['residual_score']>=.65 for m in metrics)>=required
    issues=[]
    if residual: issues.append('A supported watermark may still be visible in the cleaned area.')
    if sum(m['outside_psnr']<16 for m in metrics)>=required: issues.append('Large picture changes were found outside the cleanup area; compare the result.')
    if sum(m['new_boundary_contrast']>35 for m in metrics)>=required: issues.append('A strong cleanup boundary may be visible; compare the result.')
    return {'status':'review' if issues else 'clear','issues':issues,'sample_count':len(metrics),'metrics':metrics,'retry_recommended':residual,'watermark_checked':bool(supported and areas),'scope':'Sampled visual checks; subtle defects and unsupported marks may be missed.'}

if __name__=='__main__':
    source, output, kind, config, target=sys.argv[1:]
    options=json.loads(Path(config).read_text(encoding='utf-8'))
    cv2.setNumThreads(max(1,min(16,int(options.get('threads',4)))))
    Path(target).write_text(json.dumps(check(source,output,kind,options.get('areas',[]),options.get('supported',False),options.get('track'))),encoding='utf-8')
