from pathlib import Path
import sys, tempfile
import cv2
import numpy as np
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'bin'))
from visual_quality import check
from vision import sparkle
count=0
def test(value,label):
    global count
    assert value,label
    count+=1
    print('PASS '+label)
with tempfile.TemporaryDirectory(dir=Path(__file__).resolve().parents[1]/'storage/tmp') as folder:
    source=str(Path(folder)/'before.png'); output=str(Path(folder)/'after.png')
    canvas=np.full((512,512,3),80,dtype=np.uint8)
    cv2.imwrite(source,canvas);cv2.imwrite(output,canvas)
    test(check(source,output,'image',[],False)['status']=='clear','Unchanged picture passes visual comparison')
    test(not check(source,output,'image',[],False)['watermark_checked'],'No false claim to verify an unsupported watermark')
    cv2.imwrite(output,np.full_like(canvas,240))
    test(check(source,output,'image',[],False)['status']=='review','Major outside-area damage flagged')
    area={'x':400/512,'y':400/512,'w':60/512,'h':60/512}
    mark=sparkle(52);canvas[404:456,404:456]=cv2.cvtColor(mark,cv2.COLOR_GRAY2BGR)
    cv2.imwrite(source,canvas);cv2.imwrite(output,canvas)
    test(check(source,output,'image',[area],True)['retry_recommended'],'Remaining supported sparkle recommends conservative retry')
    cv2.imwrite(output,np.full_like(canvas,80))
    test(not check(source,output,'image',[area],True)['retry_recommended'],'Removed sparkle does not trigger another retry')
print(f'ALL {count} VISUAL QUALITY CHECKS PASSED')
