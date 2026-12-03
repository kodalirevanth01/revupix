import sys
from pathlib import Path
import cv2
import numpy as np
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'bin'))
from vision import sparkle
root=Path(sys.argv[1]);root.mkdir(parents=True,exist_ok=True)
image=np.full((360,640,3),(90,130,65),np.uint8)
star=sparkle(40)
for x,y in [(555,290),(30,25)]:
    roi=image[y:y+40,x:x+40];a=star[:,:,None]/255;roi[:]=roi*(1-a)+255*a
cv2.imwrite(str(root/'marks.png'),image)
out=cv2.VideoWriter(str(root/'moving.avi'),cv2.VideoWriter_fourcc(*'MJPG'),24,(640,360))
for i in range(72):
    frame=np.full((360,640,3),(90,130,65),np.uint8);x=500-i;y=275;roi=frame[y:y+40,x:x+40];a=star[:,:,None]/255;roi[:]=roi*(1-a)+255*a;out.write(frame)
out.release()
