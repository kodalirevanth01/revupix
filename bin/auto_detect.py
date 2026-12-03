"""Confirm stationary or moving sparkle marks using independent video frames."""
import json
import sys
import tempfile
from pathlib import Path
import cv2
import numpy as np
from vision import detect, interpolated, read_image, sparkle, track
from functools import lru_cache


def sample_frames(cap, indices):
    images = []
    for index in indices:
        cap.set(cv2.CAP_PROP_POS_FRAMES, index)
        ok, image = cap.read()
        if not ok:
            continue
        height, width = image.shape[:2]
        scale = min(1, 1000 / max(width, height))
        if scale < 1:
            image = cv2.resize(image, (round(width * scale), round(height * scale)))
        images.append(image)
    return images


@lru_cache(maxsize=64)
def sparkle_detail(size):
    template = sparkle(size).astype(np.float32)
    return template - cv2.GaussianBlur(template, (0, 0), 2)


def edge_match(gray, area):
    """Match the four curved edges locally even when clothing or furniture crosses the mark."""
    height, width = gray.shape
    size = round(min(area['w'] * width, area['h'] * height))
    left = max(0, round(area['x'] * width) - 3)
    top = max(0, round(area['y'] * height) - 3)
    patch = gray[top:top + size + 6, left:left + size + 6].astype(np.float32)
    if min(patch.shape) < 12:
        return None
    detail = patch - cv2.GaussianBlur(patch, (0, 0), 2)
    best = None
    for side in range(max(10, round(size * .75)), min(min(patch.shape) + 1, round(size * .99)), 2):
        scores = cv2.matchTemplate(detail, sparkle_detail(side), cv2.TM_CCOEFF_NORMED)
        _, score, _, (x, y) = cv2.minMaxLoc(scores)
        if best is None or score > best[0]:
            best = score, left + x + side / 2, top + y + side / 2, side
    return best


def recover_fixed_mark(images, samples):
    """Require repeated independent intensity and contour evidence at one position and scale."""
    if len(images) < 6:
        return None
    grays = [cv2.cvtColor(im, cv2.COLOR_BGR2GRAY) for im in images]
    height, width = grays[0].shape
    anchors = [s['areas'][0] for s in samples if s.get('areas') and s['confidence'] >= .85]
    tried = set()
    for anchor in anchors:
        location = (round((anchor['x'] + anchor['w']/2)*width), round((anchor['y'] + anchor['h']/2)*height))
        if location in tried:
            continue
        tried.add(location)
        stable_anchors = [
            a for a in anchors
            if abs((a['x'] + a['w']/2)*width - location[0]) <= 2
            and abs((a['y'] + a['h']/2)*height - location[1]) <= 2
            and abs(round(a['w']*width) - round(anchor['w']*width)) <= 4
        ]
        if len(stable_anchors) < 2:
            continue
        matches = [m for gray in grays if (m := edge_match(gray, anchor)) is not None]
        strong = [m for m in matches if m[0] >= .72]
        if len(strong) < 2:
            continue
        _, center_x, center_y, side = max(strong)
        aligned = [m for m in matches if m[0] >= .24 and abs(m[1]-center_x) <= 1.75
                   and abs(m[2]-center_y) <= 1.75 and abs(m[3]-side) <= 2]
        if len(aligned) < np.ceil(.75 * len(grays)):
            continue
        area = {key: float(np.median([a[key] for a in stable_anchors])) for key in ('x','y','w','h')}
        area.update(start=0, end=0, shape='sparkle')
        return {'areas': [area], 'confidence': round(float(np.median([m[0] for m in strong])),3),
                'sample_count': len(images), 'matches': len(aligned), 'method': 'fixed_contour',
                'message': 'Supported corner watermark confirmed across additional frames. Cleanup runs automatically.'}
    return None


def signature_area(width, height):
    # Supported Gemini/Veo exports inset the corner sparkle equally in both directions,
    # relative to the short edge. This is only a search hypothesis, never an erase mask.
    short = min(width, height)
    inset = short / 6
    side = short * .087
    return dict(x=1-(inset+side/2)/width, y=1-(inset+side/2)/height, w=side/width, h=side/height)


@lru_cache(maxsize=64)
def contour_octants(side):
    template = sparkle_detail(side)
    yy, xx = np.indices(template.shape)
    angle = (np.arctan2(yy-side/2, xx-side/2) + 2*np.pi) % (2*np.pi)
    octant = np.floor(angle / (np.pi/4))
    return [(octant == i) & (np.abs(template) > 14) for i in range(8)]


def recover_standard_sparkle(images):
    if len(images) < 6:
        return None
    height, width = images[0].shape[:2]
    short = min(height, width)
    if short * .0765 < 20:
        return None
    area = signature_area(width, height)
    expected_x, expected_y = width-short/6, height-short/6
    octant_scores = []
    for image in images:
        gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)
        match = edge_match(gray, area)
        if match is None:
            continue
        score, cx, cy, side = match
        if score < .27 or abs(cx-expected_x)>1.75 or abs(cy-expected_y)>1.75 or abs(side-short*.0765)>2.5:
            continue
        # Check all eight curved edges separately. A bright highlight or two crossing
        # lines can give a high template score without the complete sparkle outline.
        x, y = round(cx-side/2), round(cy-side/2)
        pad = 6
        tile = gray[y-pad:y+side+pad,x-pad:x+side+pad].astype(np.float32)
        detail = (tile-cv2.GaussianBlur(tile,(0,0),2))[pad:pad+side,pad:pad+side]
        template = sparkle_detail(side)
        scores = []
        for mask in contour_octants(side):
            reference, observed = template[mask], detail[mask]
            denom = float(np.linalg.norm(reference)*np.linalg.norm(observed))
            scores.append(float(np.dot(reference,observed))/denom if denom > 0 else 0.)
        octant_scores.append(scores)
    if len(octant_scores) < np.ceil(.75*len(images)):
        return None
    typical = np.median(octant_scores,axis=0)
    if typical.min() < .40 or np.count_nonzero(typical >= .50) < 6:
        return None
    area.update(start=0,end=0,shape='sparkle')
    return dict(areas=[area], confidence=round(float(np.median(typical)),3),
                sample_count=len(images), matches=len(octant_scores), method='signature_contour',
                message='The supported corner sparkle was confirmed by its fixed outline across frames.')

def score_location(image,area):
    h,w=image.shape[:2];scale=min(1,1000/max(w,h));gray=cv2.cvtColor(cv2.resize(image[:,:,:3],(round(w*scale),round(h*scale))),cv2.COLOR_BGR2GRAY)
    h,w=gray.shape;x=round(area['x']*w);y=round(area['y']*h);size=round(min(area['w']*w,area['h']*h));pad=max(3,round(size*.08))
    roi=gray[max(0,y-pad):min(h,y+size+pad),max(0,x-pad):min(w,x+size+pad)]
    scores=[]
    for s in range(max(10,round(size*.72)),max(12,round(size*.96)),2):
        if min(roi.shape)>=s:scores.append(cv2.minMaxLoc(cv2.matchTemplate(roi,sparkle(s),cv2.TM_CCOEFF_NORMED))[1])
    return max(scores,default=0)

def center_px(area, width, height):
    return np.array([(area['x'] + area['w']/2)*width, (area['y'] + area['h']/2)*height])


def independent_position(image, anchor):
    """Search the whole frame at the same scale as the first-frame signature."""
    gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)
    h, w = gray.shape
    extent = min(anchor['w']*w, anchor['h']*h)
    best_score = -1
    best_center = None
    for size in range(max(10,round(extent*.78)), max(12,round(extent*.96))+1, 2):
        if size > min(w,h):
            continue
        scores = cv2.matchTemplate(gray, sparkle(size), cv2.TM_CCOEFF_NORMED)
        _, score, _, (x,y) = cv2.minMaxLoc(scores)
        if score > best_score:
            best_score, best_center = score, np.array([x+size/2, y+size/2])
    return best_score, best_center


def moving_detection(source, images, samples, indices, count, fps, workdir):
    if len(images) != len(indices) or len(images) < 3 or count < 8 or not (0 < fps <= 240):
        return None
    seed = samples[0]
    if not seed.get('areas') or seed['confidence'] < .9:
        return None
    anchor = dict(seed['areas'][0],shape='sparkle')
    h,w = images[0].shape[:2]
    start = center_px(anchor,w,h)
    extent = min(anchor['w']*w,anchor['h']*h)
    # Keep the fixed-mark path fast. Only investigate motion when another sampled
    # frame has lost the initial signature or supplied a distinct strong location.
    if all(score_location(image,anchor) >= .8 and
           (not sample.get('areas') or sample['confidence'] < .9 or
            np.linalg.norm(center_px(sample['areas'][0],w,h)-start) < extent*.4)
           for image,sample in zip(images[1:],samples[1:])):
        return None
    observations = sorted({round((count-1)*i/8) for i in range(9)})
    cap = cv2.VideoCapture(source)
    try:
        checked = sample_frames(cap,observations)
    finally:
        cap.release()
    if len(checked) != len(observations):
        return None
    measured = [independent_position(frame,anchor) for frame in checked]
    strong = [(n,point) for n,(confidence,point) in zip(observations,measured) if confidence >= .87]
    if len(strong) < np.ceil(.875*len(checked)) or strong[0][0]!=0 or strong[-1][0]!=count-1:
        return None
    if np.linalg.norm(strong[0][1]-start) > extent*.12 or max(np.linalg.norm(p-start) for _,p in strong) < extent*.65:
        return None

    rejected = {'areas':[], 'confidence':seed['confidence'], 'method':'motion_unconfirmed',
                'sample_count':len(checked), 'matches':len(strong),
                'message':'A possible moving mark changed position, but its path could not be confirmed. The picture was preserved.'}
    # Once independent observations show significant displacement, a fixed mask
    # is unsafe even if template tracking loses the mark. Keep the source there.
    try:
        with tempfile.TemporaryDirectory(dir=workdir) as directory:
            result = Path(directory)/'motion.json'
            track(source,[anchor],result,Path(directory)/'progress')
            motion = json.loads(result.read_text(encoding='utf-8'))
    except (ValueError,cv2.error):
        return rejected
    points = motion['points']
    if not points or motion['minimum_confidence'] < .72:
        return rejected
    centers = [center_px(item['areas'][0],w,h) for item in points]
    if any(np.linalg.norm(b-a) > extent*.88 for a,b in zip(centers,centers[1:])):
        return rejected
    for frame_no, measured_center in strong:
        predicted = interpolated(points,frame_no/fps,[anchor])[0]
        if np.linalg.norm(center_px(predicted,w,h)-measured_center) > max(3,extent*.18):
            return rejected
    return {'areas':[anchor],'confidence':round(min(score for score,_ in measured),3),'method':'moving_sparkle',
            'sample_count':len(checked),'matches':len(strong),'track':motion,
            'message':'A moving sparkle watermark was confirmed and tracked through the clip.'}


def automatic_detection(source,kind,workdir=None):
    samples=[];images=[]
    if kind=='image':samples=[detect(read_image(source),corners_only=True)]
    else:
        cap=cv2.VideoCapture(source)
        if not cap.isOpened():raise ValueError('Cannot open video for automatic analysis')
        count=int(cap.get(cv2.CAP_PROP_FRAME_COUNT))
        fps=cap.get(cv2.CAP_PROP_FPS)
        try:
            indices = sorted({max(0, int(count * i/4)) for i in range(4)})
            images = sample_frames(cap, indices)
            samples = [detect(im, corners_only=True) for im in images]
        finally:cap.release()
        moving = moving_detection(source,images,samples,indices,count,fps,workdir)
        if moving:
            return moving
    candidates=[r for r in samples if r.get('areas') and r.get('confidence',0)>=.85]
    best=[]
    for candidate in candidates:
        a=candidate['areas'][0];cluster=[r for r in candidates if abs(r['areas'][0]['x']-a['x'])<.025 and abs(r['areas'][0]['y']-a['y'])<.025 and abs(r['areas'][0]['w']-a['w'])<.025]
        if len(cluster)>len(best):best=cluster
    required=1 if len(samples)==1 else max(2,int(np.ceil(len(samples)*.6)))
    # Once a strong anchor exists, test that location in every frame: moving
    # scenery can outscore the watermark elsewhere without making it disappear.
    matched=len(best);confidence=float(np.median([r['confidence'] for r in best])) if best else 0
    if kind=='video' and len(best)>=min(2,required):
        anchor=best[0]['areas'][0];scores=[score_location(im,anchor) for im in images]
        matched=sum(s>=.65 for s in scores);confidence=float(np.median(scores))
    elif kind=='video' and best:
        # An object in another corner can win the whole-frame search. A single
        # anchor still qualifies when the mark matches strongly at that exact
        # position in enough independent frames.
        for candidate in candidates:
            scores=[score_location(im,candidate['areas'][0]) for im in images]
            votes=sum(s>=.82 for s in scores)
            if votes>=required:
                best=[candidate];matched=votes;confidence=float(np.median(scores))
                break
    if matched>=required:
        area={k:float(np.median([r['areas'][0][k] for r in best])) for k in ('x','y','w','h')};area.update(start=0,end=0,shape='sparkle')
        return {'areas':[area],'confidence':round(confidence,3),'sample_count':len(samples),'matches':matched,'message':'Supported corner watermark detected consistently. Cleanup runs automatically.'}
    if kind == 'video' and count >= 8 and any(r.get('confidence', 0) >= .72 for r in samples):
        cap = cv2.VideoCapture(source)
        try:
            extra_indices = sorted({int(count*i/8) for i in (1,3,5,7)} - set(indices))
            extra_images = sample_frames(cap, extra_indices)
        finally:
            cap.release()
        images.extend(extra_images)
        samples.extend(detect(im, corners_only=True) for im in extra_images)
        recovered = recover_fixed_mark(images, samples) or recover_standard_sparkle(images)
        if recovered:
            return recovered
    return {'areas':[],'confidence':max([r.get('confidence',0) for r in samples],default=0),'sample_count':len(samples),'matches':len(best),'message':'No reliable supported corner watermark found. Picture areas will be preserved.'}

if __name__=='__main__':
    source,kind,target=sys.argv[1:]
    Path(target).write_text(json.dumps(automatic_detection(source,kind,Path(target).parent)),encoding='utf-8')
