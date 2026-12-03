const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {File} = require('node:buffer');

async function main() {
  const root = path.resolve(__dirname, '../public');
  let submit, markup;
  const chooser = {isConnected:true};
  const dialog = {open:true, querySelector:() => chooser};
  const batches = [], requests = [];
  const ctx = vm.createContext({
    auth:{user:null}, view:'home', uploading:false, state:{retained_videos:10}, File,
    document:{getElementById:() => dialog},
    modal:(_title, body, _label, callback) => {markup=body; submit=callback;},
    fetch:async url => {
      requests.push(url);
      const data=fs.readFileSync(path.join(root,url));
      const png=url.endsWith('.png');
      assert.equal(png ? data.subarray(1,4).toString() : data.subarray(4,8).toString(),png?'PNG':'ftyp');
      return {ok:true, blob:async () => new Blob([data],{type:png?'image/png':'video/mp4'})};
    },
    act:callback => callback(),
    startCleanupBatch:files => batches.push(files)
  });
  vm.runInContext(fs.readFileSync(path.join(root,'assets/workspace-sample.js'),'utf8'),ctx);
  ctx.startStudioSample();
  assert.equal(submit,undefined);
  ctx.auth.user={id:1};
  ctx.startStudioSample();
  assert.match(markup,/PNG uses no video credits/);
  assert.doesNotMatch(markup,/type="radio"|\.mp4/i);
  assert.deepEqual(requests,[]);
  await submit({});
  assert.deepEqual(batches.map(batch=>[batch.length,batch[0].name,batch[0].type]),[
    [1,'Alpine sample.png','image/png']
  ]);
  assert.deepEqual(requests,['assets/samples/alpine-corner.png']);
  chooser.isConnected=false;
  await submit({});
  assert.equal(batches.length,1);
  console.log('PASS samples are opt-in, authenticated, valid packaged media and use the regular upload path; cancellation suppresses upload.');
}
main().catch(error=>{console.error(error);process.exitCode=1;});
