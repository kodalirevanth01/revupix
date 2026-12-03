'use strict';

function startStudioSample() {
  if (!auth.user || view !== 'home' || uploading) return;
  const description = '<p class="sample-description">Clean the sample alpine image, then compare the result with the original. This PNG uses no video credits.</p>';
  modal('Try a sample image', description, 'Clean sample image', async () => {
    const dialog = document.getElementById('dialog');
    const prompt = dialog.querySelector('.sample-description');
    const response = await fetch('assets/samples/alpine-corner.png', {credentials:'same-origin'});
    if (!response.ok) throw new Error('The sample image could not load. Please try again.');
    const blob = await response.blob();
    const header = new Uint8Array(await blob.slice(0,8).arrayBuffer());
    if (![137,80,78,71,13,10,26,10].every((byte,index) => header[index] === byte)) {
      throw new Error('The sample image is unavailable. Please try again.');
    }
    if (!dialog.open || !prompt.isConnected || view !== 'home' || uploading) return;
    const file = new File([blob], 'Alpine sample.png', {type:'image/png', lastModified:0});
    void act(() => startCleanupBatch([file]));
  });
}
