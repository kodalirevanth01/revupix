"""A second pass needs independent, persistent shape evidence even with a confident proposal."""
from pathlib import Path
import sys

import cv2
import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'bin'))
from auto_detect import recover_fixed_mark, recover_standard_sparkle
from vision import cleanup, sparkle


def main():
    height, width, side = 270, 480, 27
    x, y = 423, 217
    area = dict(x=(x-2)/width, y=(y-2)/height, w=(side+4)/width, h=(side+4)/height)
    proposals = [dict(areas=[area], confidence=.94) if i in (0, 4)
                 else dict(areas=[], confidence=.5) for i in range(8)]
    alpha = sparkle(side)[:, :, None].astype('float32')/255 * .29
    random = np.random.default_rng(214)
    originals, marked, transient = [], [], []
    for index in range(8):
        texture = random.normal(82, 51, (height, width, 3)).clip(0,255).astype(np.uint8)
        frame = cv2.GaussianBlur(texture, (5, 5), 1.2)
        originals.append(frame)
        overlay = frame.copy()
        tile = overlay[y:y+side, x:x+side]
        tile[:] = (1-alpha)*tile + 255*alpha
        marked.append(overlay)
        transient.append(overlay if index in (0,4) else frame)
    result = recover_fixed_mark(marked,proposals)
    assert result and result['matches']==8 and result['areas'][0]['shape']=='sparkle'
    print('PASS A stationary translucent corner sparkle is confirmed on textured backgrounds.')
    restored = cleanup(marked[0],result['areas'])
    error=lambda im: np.abs(im.astype('float32')-originals[0].astype('float32'))[y:y+side,x:x+side].mean()
    assert error(restored) < error(marked[0]) * .65
    print('PASS The confirmed location reduces reconstruction error against known original pixels.')
    assert recover_fixed_mark(originals, proposals) is None
    assert recover_fixed_mark(transient, proposals) is None
    assert recover_fixed_mark(marked, proposals[:4]+[dict(areas=[],confidence=0)]*4) is None
    print('PASS Weak texture, transient marks and a single proposal do not trigger the fallback.')
    height, width = 562, 1000
    size = round(min(width,height)*.0765)
    cx, cy = round(width-height/6), round(height-height/6)
    left, top = cx-size//2, cy-size//2
    backgrounds = [cv2.GaussianBlur(random.integers(0,150,(height,width,3),dtype=np.uint8),(5,5),1.3)
                   for _ in range(8)]
    def composite(shape):
        mask=shape[:, :, None].astype(np.float32)/255*.28
        result=[]
        for background in backgrounds:
            im=background.copy()
            tile=im[top:top+size,left:left+size]
            tile[:]=tile*(1-mask)+255*mask
            result.append(im)
        return result
    marked=composite(sparkle(size))
    assert recover_standard_sparkle(marked)['matches'] == 8
    assert recover_standard_sparkle(backgrounds) is None
    assert recover_standard_sparkle(marked[:3]+backgrounds[3:]) is None
    # These deliberately occupy the expected corner at the expected size.
    circle=np.zeros((size,size),np.uint8)
    cv2.circle(circle,(size//2,size//2),size//2-3,255,-1)
    cross=np.zeros_like(circle)
    cv2.line(cross,(size//2,0),(size//2,size-1),255,4)
    cv2.line(cross,(0,size//2),(size-1,size//2),255,4)
    assert all(recover_standard_sparkle(composite(shape)) is None for shape in (circle,cross))
    print('PASS Signature fallback verifies the complete contour and rejects nearby lookalikes.')


if __name__ == '__main__':
    main()
