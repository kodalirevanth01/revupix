'use strict';
// Exercise batch processing and the optional editor through their actual UI handlers.
const {readFileSync} = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = readFileSync(path.join(__dirname, '../public/assets/studio.js'), 'utf8').trimEnd();
assert(source.endsWith('init();'));
const nodes = new Map();
function element(key) {
  if (!nodes.has(key)) nodes.set(key, {dataset: {}, addEventListener(type, fn) { this[type] = fn; }});
  return nodes.get(key);
}
const buttons = new Map();
function button(selector, dataset) {
  const b = {...element(selector), dataset};
  buttons.set(selector, [b]);
  return b;
}
const calls = [];
let reply;
const context = vm.createContext({
  document: {querySelector: element, querySelectorAll: query => buttons.get(query) || []},
  window: {addEventListener() {}}, history: {pushState() {}}, setInterval() {}, setTimeout() {}, clearTimeout() {},
  fetch: async (url, options) => {
    calls.push({url, body: JSON.parse(options.body)});
    return {ok: true, json: async () => reply};
  },
});
const run = code => vm.runInContext(code, context);
run(source.slice(0, -'init();'.length));
run("view='batch';step=3;batch={id:70};files=[{id:10,status:'failed',kind:'video',name:'failed.mp4',auto_finish_eligible:true},{id:11,status:'done',kind:'video',name:'finished.mp4',auto_finish_eligible:false},{id:12,status:'ready',kind:'video',name:'later.mp4',auto_finish_eligible:false,auto_wait_until:'2026-12-01 18:30:00'}];state={retention:{unlimited:true},account:{remaining:0}};jobs=[];checked=new Set([11]);");
run("function bindSupportButtons(){}; function qualityHTML(){return ''}; function updateLiveView(){}; async function refreshBatch(){}; function renderJobSummary(){};");
const correct=button('[data-correct-file]', {correctFile:'11'});
const compare=button('[data-compare-file]', {compareFile:'11'});
(async () => {
  reply = {queued:1, waiting:1, already_done:1, already_active:0, skipped:0, blocked:[]};
  run('renderResultStep()');
  const markup=element('#step-body').innerHTML;
  assert.match(markup, /Process all files/);
  assert.match(markup, /will start automatically when allowance is available/);
  assert.doesNotMatch(markup, /data-retry-auto|data-check=|Fine-tune/);
  const submit=element('#finish-batch').click;
  await Promise.all([submit(),submit()]);
  assert.deepEqual(calls.splice(0), [{url:'product-api.php?action=batch.autofinish',body:{batch:70}}]);
  console.log('PASS one batch action at zero remaining allowance ignores file selection and repeated clicks');
  reply = {...reply,blocked:[{id:10,reason:'Unsupported <clip>'}]};
  await submit();
  assert.match(element('#step-body').innerHTML,/failed.mp4 · Unsupported &lt;clip&gt;/);
  calls.length=0;
  run("files[0].auto_finish_eligible=false;files[0].auto_wait_until='2026-12-01 18:30:00';renderResultStep()");
  assert.doesNotMatch(element('#step-body').innerHTML, /id="finish-batch"|could not start/);
  assert.match(element('#step-body').innerHTML, /2 videos will start automatically/);
  const cancel=element('#cancel-waiting');
  await cancel.click({currentTarget:cancel});
  assert.deepEqual(calls.splice(0), [{url:'product-api.php?action=cancel',body:{batch:70,ids:[10,12]}}]);
  console.log('PASS queued-for-later files show a reset time without requiring another click');
  console.log('PASS cancel waiting files sends only the deferred IDs');
  run('function renderBatch(){}');
  compare.onclick();
  assert.equal(run("selected===11 && step===4 && comparison==='compare'"),true);
  correct.onclick();
  assert.equal(run("selected===11 && checked.size===1 && checked.has(11) && step===2 && comparison==='original'"),true);
  run('function renderEditor(){};function renderFileList(){};renderReviewStep();');
  await element('#clean-selected').click();
  assert.deepEqual(calls.pop().body, {batch:70,ids:[11],reprocess:true});
  console.log('PASS compare is read-only, while deliberate advanced edits can still be rendered');
  reply={id:99};
  run('let uploaded;function projectTools(){};async function loadBatch(id){batch={id};} async function uploadFiles(list){uploaded=list.map(file=>file.name);} renderHome();');
  assert.match(element('#main').innerHTML,/id="new-files" multiple/);
  await element('#new-files').change({target:{files:[{name:'first.mp4'},{name:'second.mp4'}]}});
  assert.equal(run('batch.id'),99);
  assert.deepEqual(Array.from(run('uploaded')),['first.mp4','second.mp4']);
  assert.equal(calls.pop().url,'api.php?action=batch.create');
  console.log('PASS selecting multiple files on Home creates their batch and starts upload without a name or settings dialog');
  assert.equal(calls.length,0);
})().catch(e=>{console.error(e);process.exitCode=1;});

