"""Local vision, safe vector rasterization, fonts and streaming ZIP64 archives."""
import json, sys, pathlib, shutil, re, zipfile, hashlib
ROOT=pathlib.Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT/'tools/premiumlib'))
sys.stdout.reconfigure(encoding='utf-8')
sys.stderr.reconfigure(encoding='utf-8')

def frames(r):
    import cv2
    cap=cv2.VideoCapture(r['source']); duration=float(r.get('duration',0))
    for t in sorted(set([0.1, max(.1,duration*.25), max(.1,duration*.5), max(.1,duration*.75), max(.1,duration-.2)])):
        cap.set(cv2.CAP_PROP_POS_MSEC,t*1000); ok,frame=cap.read()
        if ok: yield t,frame
    cap.release()

def analyze(r):
    import cv2, numpy as np
    detector=cv2.CascadeClassifier(cv2.data.haarcascades+'haarcascade_frontalface_default.xml')
    scores={p:[] for p in ['tl','tr','bl','br']}; light={p:[] for p in scores}; found=[]; track=[]
    for t,frame in frames(r):
        h,w=frame.shape[:2]; gray=cv2.cvtColor(frame,cv2.COLOR_BGR2GRAY)
        scale=min(1,640/w); small=cv2.resize(gray,None,fx=scale,fy=scale)
        faces=detector.detectMultiScale(small,1.1,5,minSize=(24,24))
        boxes=[{'x':float(x/scale/w),'y':float(y/scale/h),'w':float(fw/scale/w),'h':float(fh/scale/h)} for x,y,fw,fh in faces]
        found.extend([dict(b,t=round(t,3)) for b in boxes])
        if boxes:
            biggest=max(boxes,key=lambda b:b['w']*b['h']);track.append({'t':round(t,3),'x':biggest['x']+biggest['w']/2,'y':biggest['y']+biggest['h']/2})
        edges=cv2.Canny(gray,80,160)
        for p in scores:
            x=.03 if p.endswith('l') else .67; y=.05 if p.startswith('t') else .70
            region=edges[int(y*h):int((y+.22)*h),int(x*w):int((x+.3)*w)]
            score=float(np.mean(region)/255) + (.13 if p.startswith('b') else 0)
            for b in boxes:
                if b['x']<x+.3 and b['x']+b['w']>x and b['y']<y+.22 and b['y']+b['h']>y: score+=2
            scores[p].append(score);light[p].append(float(np.mean(gray[int(y*h):int((y+.22)*h),int(x*w):int((x+.3)*w)])))
    if not any(scores.values()): raise ValueError('No decodable analysis frames')
    ranking=sorted(({'corner':p,'score':round(sum(s)/len(s),4),'plate':'black' if sum(light[p])/len(light[p])>127 else 'white'} for p,s in scores.items()),key=lambda v:v['score'])
    return {'method':'Sampled local face detection and edge density; bottom caption area reserved. Review suggestions before export.', 'faces':found,'track':track,'ranking':ranking,'suggested':ranking[0], 'subject': 'face' if track else 'center fallback'}

def quality(r):
    import cv2
    checks=[]; expected=r.get('qr',[]); seen=set();sampled=0
    qr=cv2.QRCodeDetector()
    for t,f in frames(r):
        sampled+=1
        try:
            ok,values,_,_=qr.detectAndDecodeMulti(f)
            if ok:seen.update(values)
            value,_,_=qr.detectAndDecode(f)
            if value:seen.add(value)
        except cv2.error: pass
    for text in expected: checks.append({'check':'QR readability','status':'pass' if text in seen else 'warning','detail':'Decoded in sampled frames' if text in seen else 'Not decoded in sampled frames; enlarge the QR and review its timing/contrast.'})
    return {'checks':checks,'sampled_frames':sampled,'note':'Sampling cannot guarantee every frame or scan device.'}

def main(r):
    action=r['action']
    if action=='analyze':return analyze(r)
    if action=='quality':return quality(r)
    if action=='zip':
        target=pathlib.Path(r['output']);names=set()
        try:
            with zipfile.ZipFile(target,'w',compression=zipfile.ZIP_STORED,allowZip64=True) as z:
                for path,name in r['files']:
                    name=re.sub(r'[^\w. -]','_',name).strip('. ')[:220] or 'file'
                    if name in names: raise ValueError('Duplicate archive filename')
                    names.add(name)
                    with open(path,'rb') as src,z.open(name,'w',force_zip64=True) as dst:shutil.copyfileobj(src,dst,1024*1024)
            digest=hashlib.file_digest(target.open('rb'),'sha256').hexdigest()
            return {'bytes':target.stat().st_size,'sha256':digest,'files':len(names),'zip64':True}
        except Exception:
            target.unlink(missing_ok=True);raise
    if action=='animation':
        from PIL import Image, ImageSequence
        with Image.open(r['source']) as im:
            count=getattr(im,'n_frames',1)
            if count<=1:return {'animated':False}
            if count>600 or count*im.width*im.height>100_000_000:raise ValueError('Animated logo exceeds 600 frames or 100 million decoded pixels')
            images=[];durations=[]
            for frame in ImageSequence.Iterator(im):
                images.append(frame.convert('RGBA').copy());durations.append(max(20,frame.info.get('duration',100)))
            if sum(durations)>60000:raise ValueError('Animated logo exceeds 60 seconds')
            images[0].save(r['output'],format='PNG',save_all=True,append_images=images[1:],duration=durations,loop=0)
            return {'animated':True,'duration':sum(durations)/1000}
    if action=='font':
        from fontTools.ttLib import TTFont
        with TTFont(r['source'],lazy=False) as font:
            if 'glyf' not in font and 'CFF ' not in font and 'CFF2' not in font:raise ValueError('Font has no outlines')
            family=font['name'].getDebugName(1) or 'Custom font'
            return {'family':family,'glyphs':len(font.getGlyphOrder())}
    if action=='svg':
        import xml.etree.ElementTree as ET, resvg_py
        text=pathlib.Path(r['source']).read_text(encoding='utf-8')
        if len(text)>2_000_000 or re.search(r'<!|@import|url\(\s*["\x27]?(?!#)|data:',text,re.I):raise ValueError('SVG external resources and declarations are not allowed')
        tree=ET.fromstring(text)
        if tree.tag.split('}')[-1]!='svg':raise ValueError('Expected SVG')
        for node in tree.iter():
            if node.tag.split('}')[-1] in ['script','foreignObject','image','animate','set','animateTransform']:raise ValueError('Unsupported active SVG element')
            for name,value in node.attrib.items():
                if name.lower().startswith('on') or (name.split('}')[-1]=='href' and not value.startswith('#')):raise ValueError('External SVG references are not allowed')
        png=resvg_py.svg_to_bytes(svg_string=text,width=1600,skip_system_fonts=True)
        pathlib.Path(r['output']).write_bytes(png);return {'ok':True}
    raise ValueError('Unknown local operation')

if __name__=='__main__':
    print(json.dumps(main(json.loads(pathlib.Path(sys.argv[1]).read_text(encoding='utf-8'))),ensure_ascii=False))
