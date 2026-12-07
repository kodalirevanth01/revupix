'use strict';

function startStudioSample() {
  if (!auth.user || view !== 'home' || uploading) return;
  const samples = {
    image:{path:'assets/samples/alpine-corner.png', name:'Alpine sample.png', type:'image/png'},
    video:{path:'assets/samples/alpine-corner.mp4', name:'Alpine sample.mp4', type:'video/mp4'}
  };
  const limit = Number(state.retained_videos);
  const retention = state.retention?.unlimited || !Number.isInteger(limit) || limit < 1
    ? 'Your usual storage allowance applies.'
    : 'Your plan keeps ' + limit + ' finished videos. At the limit, completing this video removes the oldest saved video and its uploaded copy.';
  const options = '<p>Clean a sample alpine scene in your workspace. Compare the result with the original when it is ready.</p>' +
    '<fieldset class="sample-options"><legend>Choose a sample</legend>' +
      '<label class="sample-option"><input type="radio" name="sample" value="image" checked>' +
        '<span><strong>Sample image</strong><small>PNG · Uses no video credits</small></span></label>' +
      '<label class="sample-option"><input type="radio" name="sample" value="video">' +
        '<span><strong>5-second video</strong><small>MP4 with audio · Counts as one video when completed. ' + retention + '</small></span></label>' +
    '</fieldset>';
  modal('Try a sample', options, 'Clean sample', async values => {
    if (!Object.hasOwn(samples, values.sample)) throw new Error('Choose an image or video sample.');
    const selected = samples[values.sample];
    const dialog = document.getElementById('dialog');
    const choice = dialog.querySelector('.sample-options');
    const response = await fetch(selected.path, {credentials:'same-origin'});
    if (!response.ok) throw new Error('The sample could not load. Please try again.');
    const blob = await response.blob();
    // Some hosts serve downloadable samples as application/octet-stream.
    const header = new Uint8Array(await blob.slice(0,12).arrayBuffer());
    const valid = values.sample === 'image'
      ? [137,80,78,71,13,10,26,10].every((byte,index) => header[index] === byte)
      : String.fromCharCode(...header.slice(4,8)) === 'ftyp';
    if (!valid) throw new Error('The sample file is unavailable. Please try again.');
    // Closing the chooser while its file is loading must cancel the upload.
    if (!dialog.open || !choice.isConnected || view !== 'home' || uploading) return;
    const file = new File([blob], selected.name, {type:selected.type, lastModified:0});
    // The shared modal closes after preparation so the normal batch upload can
    // show its own progress, errors, allowance checks and retry controls.
    void act(() => startCleanupBatch([file]));
  });
}
