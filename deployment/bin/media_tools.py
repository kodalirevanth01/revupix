"""Local image inpainting and ZIP64 packaging. No network services."""
import json
import sys
import zipfile
from pathlib import Path

def inpaint(source, target, region):
    import cv2
    import numpy as np
    cv2.setNumThreads(4)
    image = cv2.imdecode(np.fromfile(source, dtype=np.uint8), cv2.IMREAD_UNCHANGED)
    if image is None:
        raise ValueError("Cannot decode image")
    if image.dtype != np.uint8:
        raise ValueError("Use an 8-bit image; 16-bit/HDR image processing is not supported")
    h, w = image.shape[:2]
    region = json.loads(region)
    x0, y0 = max(0, int(region['x']*w)), max(0, int(region['y']*h))
    x1, y1 = min(w, int(__import__('math').ceil((region['x']+region['w'])*w))), min(h, int(__import__('math').ceil((region['y']+region['h'])*h)))
    mask = np.zeros((h, w), dtype=np.uint8)
    mask[y0:y1, x0:x1] = 255
    if image.ndim == 3 and image.shape[2] == 4:
        color = cv2.inpaint(image[:,:,:3], mask, 3, cv2.INPAINT_TELEA)
        # Keep original transparency outside the selected watermark area.
        alpha = cv2.inpaint(image[:,:,3], mask, 3, cv2.INPAINT_TELEA)
        result = np.dstack((color, alpha))
    else:
        result = cv2.inpaint(image, mask, 3, cv2.INPAINT_TELEA)
    ok, encoded = cv2.imencode('.png', result)
    if not ok:
        raise ValueError('Cannot encode output')
    encoded.tofile(target)

def archive(manifest, target):
    files = json.loads(Path(manifest).read_text(encoding='utf-8'))
    with zipfile.ZipFile(target, 'w', compression=zipfile.ZIP_STORED, allowZip64=True) as output:
        for item in files:
            output.write(item['path'], item['name'])

if __name__ == '__main__':
    if sys.argv[1] == 'inpaint':
        inpaint(*sys.argv[2:])
    elif sys.argv[1] == 'archive':
        archive(*sys.argv[2:])
    else:
        raise ValueError('Unknown operation')
