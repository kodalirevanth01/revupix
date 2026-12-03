const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = file => fs.readFileSync(path.join(__dirname, '../public/assets', file), 'utf8');

async function main() {
  const location = new URL('http://localhost/studio/app.php#brand/batch');
  const history = {replaceState(_state, _title, address) { location.hash = new URL(address, location).hash; }};
  const alerts = [];
  const frame = {};
  const outer = vm.createContext({
    location, history, URL, document:{querySelector:() => frame},
    toast:message => alerts.push(message), suiteBrandRoute:route => route
  });
  vm.runInContext(source('brand-workspace.js'), outer);

  const childLocation = new URL('http://localhost/studio/brand/?workspace=1#batch');
  const edits = [];
  const child = vm.createContext({
    location:childLocation,
    parent:{location, brandWorkspaceChanged:outer.brandWorkspaceChanged},
    page:'batch', user:null, data:{projects:[{id:17}]}, dirty:false, batchDirty:false, editor:null,
    busy:false, batchApplying:false, batchWorkspace:{id:1}, modal:{open:false},
    app:{innerHTML:''}, studioStep:1, studioGroup:() => 'batch', studioPageTabs:() => '',
    document:{getElementById:id => id === 'studio-content' ? {} : null, querySelector:() => null},
    refresh:async () => {}, edits
  });
  vm.runInContext(`
    const window = this;
    window.history = {replaceState(a,b,url) {location.hash = url;}};
    function studioRoute(){return page === 'editor' ? 'project/' + editor.id : page;}
    async function navigate(target, options){edits.push(['navigate',target,options.replace]);page=target;location.hash=target;}
    async function openProject(id,options){edits.push(['project',id,options.replace]);editor={id};page='editor';dirty=false;}
    async function saveProject(){edits.push(['save-project']);dirty=false;}
    async function batchSave(){edits.push(['save-batch']);batchDirty=false;}
    function auth(){} function shell(){} function footer(){}
  `, child);
  vm.runInContext(source('suite-brand.js'), child);
  frame.contentWindow = vm.runInContext('window', child);

  child.shell('');
  assert.match(child.app.innerHTML,/brand-tool-enter/);
  child.shell('');
  assert.doesNotMatch(child.app.innerHTML,/brand-(tool-enter|step-forward|step-back)/);
  child.studioStep = 2;
  child.shell('');
  assert.match(child.app.innerHTML,/brand-step-forward/);
  child.studioStep = 1;
  child.shell('');
  assert.match(child.app.innerHTML,/brand-step-back/);

  await child.navigate('projects');
  child.shell('');
  assert.match(child.app.innerHTML,/brand-tool-enter/);
  child.shell('');
  assert.doesNotMatch(child.app.innerHTML,/brand-tool-enter/);
  assert.equal(location.hash, '#brand/projects');
  assert.deepEqual(structuredClone(edits.pop()), ['navigate','projects',true]);
  await child.openProject(17);
  assert.equal(location.hash, '#brand/project/17');
  assert.deepEqual(structuredClone(edits.pop()), ['project',17,true]);

  vm.runInContext('dirty=true', child);
  location.hash = '#brand/premium/captions';
  assert.equal(await outer.allowBrandWorkspaceRoute('brand/premium/captions','brand/project/17'),true);
  await child.workspaceBrand.show('premium/captions');
  assert.equal(child.workspaceBrand.current(), 'premium/captions');
  assert.deepEqual(structuredClone(edits.splice(0)), [['save-project'],['navigate','premium/captions',true]]);
  // A delayed navigation must yield to the user's most recent address.
  await child.workspaceBrand.show('batch');
  assert.equal(child.workspaceBrand.current(), 'premium/captions');

  vm.runInContext('busy=true', child);
  location.hash = '#downloads';
  assert.equal(await outer.allowBrandWorkspaceRoute('downloads','brand/premium/captions'),false);
  assert.equal(location.hash, '#brand/premium/captions');
  assert.equal(alerts.length, 1);
  vm.runInContext('busy=false; batchDirty=true', child);
  await child.navigate('tools');
  assert.equal(location.hash, '#tools');
  assert.deepEqual(structuredClone(edits.pop()), ['save-batch']);

  const previous = location.hash;
  outer.brandWorkspaceChanged({},'project/123',previous);
  assert.equal(location.hash,previous);
  console.log('PASS shared branding routes, project links, draft saves, active-upload guard and motion on navigation only.');
}
main().catch(error => { console.error(error);process.exitCode = 1; });
