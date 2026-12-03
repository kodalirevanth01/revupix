"""Behavior checks for static patch shimmer and motion/cut protection."""
import sys
from pathlib import Path
import numpy as np
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'bin'))
from vision import steady_cleanup, cleanup, sparkle
source=np.full((180,320,3),100,np.uint8)
area={'x':.5,'y':.5,'w':.1,'h':.1,'start':0,'end':0}
last=source.copy();raw=[];smoothed=[]
for i in range(40):
    current=source.copy();current[90:108,160:192]=100+(12 if i%2 else -12)
    raw.append(current[95,165,0]);last=steady_cleanup(current,source,last,source,[area],i/25+1,[area]);smoothed.append(last[95,165,0])
assert np.std(smoothed[5:])<np.std(raw[5:])*.7
print('PASS Static cleanup-patch shimmer reduced across a controlled sequence')
assert np.array_equal(last[:80],source[:80])
print('PASS Pixels outside removal areas remain unchanged')
cut=np.full_like(source,220);clean=cut.copy();clean[90:108,160:192]=190
assert np.array_equal(steady_cleanup(clean.copy(),cut,last,source,[area],2,[area]),clean)
print('PASS Scene cut does not blend previous scene into the new patch')
moving=dict(area,x=.7)
assert np.array_equal(steady_cleanup(clean.copy(),source,last,source,[moving],2,[area]),clean)
print('PASS Moving selection does not blend an unmatched old area')
background=np.full((140,160,3),(32,75,125),np.uint8)
for x in range(160):
    background[int(56+.22*x):,x]=(12,14,15)
marked=background.copy()
alpha=sparkle(48)[:,:,None].astype(np.float32)*(.4/255)
marked[44:92,52:100]=np.rint(marked[44:92,52:100]*(1-alpha)+255*alpha)
area={'x':48/160,'y':40/140,'w':56/160,'h':56/140,'shape':'sparkle'}
restored=cleanup(marked,[area])
error=lambda a,b:np.abs(a.astype(float)-b.astype(float)).mean()
assert error(restored,background) < .25*error(marked,background)
print('PASS Cleanup preserves a slanted background edge under a translucent sparkle')
print('ALL 5 TEMPORAL CARE CHECKS PASSED')
