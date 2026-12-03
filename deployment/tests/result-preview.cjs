'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const publicDir = path.join(__dirname, '../public');
const source = fs.readFileSync(path.join(publicDir, 'assets/studio.js'), 'utf8').trimEnd();
const pages = fs.readFileSync(path.join(publicDir, 'assets/pages.js'), 'utf8');
const shell = fs.readFileSync(path.join(publicDir, 'studio-shell.php'), 'utf8');
assert(source.endsWith('init();'));

const nodes = new Map();
function element(tagName = 'div') {
  return {
    tagName: tagName.toUpperCase(), dataset: {}, isConnected: true,
    addEventListener(type, fn) { this['on' + type] = fn; },
    setAttribute(key, value) { this[key] = value; },
    removeAttribute(key) { delete this[key]; },
    append(child) { this.firstElementChild = child; },
    replaceChildren() { this.firstElementChild = null; },
    showModal() { this.open = true; },
    close() { this.open = false; this.onclose(); },
    focus() { this.focused = true; },
    play() { this.played = true; return Promise.resolve(); },
    pause() { this.paused = true; },
    load() { this.loaded = true; }
  };
}
function node(selector) {
  if (!nodes.has(selector)) nodes.set(selector, element());
  return nodes.get(selector);
}
const rows = [
  {id: 7, batch_id: 2, name: 'Portrait & motion.mp4', kind: 'video', status: 'done'},
  {id: 9, batch_id: 3, name: 'Artwork.png', kind: 'image', status: 'done'}
];
const triggers = rows.map(row => {
  const button = element('button');
  button.dataset.previewResult = String(row.id);
  return button;
});
const fixtures = {
  bootstrap: {user: {id: 5}, batches: [{id: 2, name: 'Studio reels'}, {id: 3, name: 'Stills'}], account: {}, retention: {}},
  storage: {files: [...rows, {id: 12, status: 'expired', name: 'Expired'}]}
};
const context = vm.createContext({
  rows,
  document: {
    querySelector: node,
    querySelectorAll: query => query === '[data-preview-result]' ? triggers : [],
    createElement: element
  },
  window: {addEventListener() {}}, setInterval() {},
  fetch: async url => ({ok:true, json: async () => fixtures[url.split('action=')[1]]})
});
const run = code => vm.runInContext(code, context);
run(source.slice(0, -'init();'.length));
run(pages);
run('function bindSupportButtons() {} async function renderRetentionStatus() {}');

(async () => {
  await run('renderDownloads()');
  assert.match(node('#main').innerHTML, /Play video: Portrait &amp; motion.mp4/);
  assert.match(node('#main').innerHTML, /View image: Artwork.png/);
  assert.doesNotMatch(node('#main').innerHTML, /data-preview-result="12"/);
  assert.match(node('#main').innerHTML, /href="#batch\/2\/compare\/7"/);
  node('#library-zip-batch').onchange({currentTarget:{value:'3'}});
  assert.equal(node('#library-zip-download').href, 'download.php?batch=3');
  assert.match(shell, /<dialog id="cleaned-player" aria-labelledby="cleaned-player-title">/);
  const stage = node('#cleaned-player-stage');
  const dialog = node('#cleaned-player');
  triggers[0].onclick();
  const video = stage.firstElementChild;
  assert.equal(dialog.open, true);
  assert.equal(video.src, 'file.php?id=7&type=output');
  assert.equal(video.tagName, 'VIDEO');
  assert(video.controls && video.playsInline && video.played);
  assert.equal(node('#cleaned-player-prev').disabled, true);
  assert.equal(node('#cleaned-player-next').disabled, false);
  assert.equal(node('#cleaned-player-download').href, 'file.php?id=7&type=output&download=1');
  assert.equal(node('#cleaned-player-zip').href, 'download.php?batch=2');

  video.currentTime = 4;
  run('wireDownloadCards(rows)');
  assert.equal(stage.firstElementChild, video);
  assert.equal(stage.firstElementChild.currentTime, 4);
  node('#cleaned-player-next').onclick();
  assert(video.paused && video.loaded && !video.src);
  const image = stage.firstElementChild;
  assert.equal(image.tagName, 'IMG');
  assert.equal(image.src, 'file.php?id=9&type=output');
  assert.equal(node('#cleaned-player-next').disabled, true);
  assert.equal(node('#cleaned-player-zip').href, 'download.php?batch=3');
  image.onerror();
  assert.equal(node('#cleaned-player-message').hidden, false);
  node('#cleaned-player-prev').onclick();
  assert.equal(node('#cleaned-player-message').hidden, true);
  node('#cleaned-player-close').onclick();
  assert.equal(dialog.open, false);
  assert.equal(stage.firstElementChild, null);
  assert(triggers[0].focused);
  console.log('PASS cleaned video playback, image viewing, poll continuity, navigation, download links and close');
})().catch(error => {console.error(error); process.exitCode = 1;});
