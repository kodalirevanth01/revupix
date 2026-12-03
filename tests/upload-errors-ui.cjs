'use strict';
// Executes the shipped upload handler and request/refresh functions with a
// deterministic API and minimal DOM. This is not a PHP or browser layout test.
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
const {File}=require('node:buffer');
const source=fs.readFileSync(path.join(__dirname,'../public/assets/studio.js'),'utf8').trimEnd();
assert(source.endsWith('init();'));
let checks=0;
function check(value,label){assert.ok(value,label);checks++;}
function reply(body,status=200){return {ok:status>=200&&status<300,status,json:async()=>body};}
function file(name='clip.mp4'){return new File([Buffer.alloc(256,65)],name,{lastModified:1234});}
function harness(options={}){
  const nodes=new Map(),requests=[],manifests=[],messages=[],rows=[],positions=new Map(),prefixChecks=[];
  let batchReads=0,nextId=10;
  const node=selector=>{
    if(!nodes.has(selector))nodes.set(selector,{dataset:{},markup:'',htmlWrites:0,set innerHTML(value){this.markup=value;this.htmlWrites++;},get innerHTML(){return this.markup;},textContent:'',disabled:false,hidden:false,querySelector:node,querySelectorAll:()=>[],addEventListener(){}});
    return nodes.get(selector);
  };
  const location={href:'https://example.test/public/app.php#batch/5',hash:'#batch/5',assign(value){this.assigned=value;}};
  const context=vm.createContext({
    console,URL,document:{querySelector:node,querySelectorAll:()=>[]},location,
    window:{addEventListener(){}},setInterval(){},setTimeout:callback=>callback(),clearTimeout(){},
    manifests,messages,prefixChecks,
    fileIdentity:async()=>options.identityError?Promise.reject(new Error(options.identityError)):'a'.repeat(64),
    verifyUploadPrefix:async(f,pieces)=>{prefixChecks.push({name:f.name,pieces});return options.prefixMatches!==false;},
    resumeManifest:async(id,value)=>manifests.push({id,value}),
    fetch:async(url,request={})=>{
      const parsed=new URL(url,location.href),action=parsed.searchParams.get('action');
      const payload=typeof request.body==='string'?JSON.parse(request.body):null;
      const entry={action,url,payload,headers:request.headers};requests.push(entry);
      const state={rows,positions,requests,payload,request,batchReads};
      if(action==='batch.uploading')return await options.batchUploading?.(payload,state)||reply({ok:true});
      if(action==='upload.start'){
        const custom=await options.start?.(state);if(custom)return custom;
        const row={id:nextId++,batch_id:5,name:payload.name,expected_bytes:payload.size,status:'uploading',kind:null,source_bytes:0};
        rows.push(row);positions.set(row.id,options.initialOffset||0);
        return reply({id:row.id,offset:positions.get(row.id),pieces:options.initialOffset?[{bytes:options.initialOffset,sha256:'fixture'}]:[]});
      }
      if(action==='upload.chunk'){
        const id=Number(parsed.searchParams.get('id')),row=rows.find(item=>item.id===id);
        const custom=await options.chunk?.(row,state);if(custom)return custom;
        const offset=Number(request.headers['X-Upload-Offset'])+request.body.size;positions.set(id,offset);
        return reply({offset});
      }
      if(action==='upload.offset'){
        const id=Number(parsed.searchParams.get('id'));
        return reply({offset:positions.get(id)||0,status:rows.find(row=>row.id===id)?.status||'uploading'});
      }
      if(action==='upload.finish'){
        const row=rows.find(item=>item.id===payload.id);
        const custom=await options.finish?.(row,state);if(custom)return custom;
        Object.assign(row,{status:'queued',kind:'video',source_bytes:row.expected_bytes});
        return reply({ok:true});
      }
      if(action==='batch'){
        batchReads++;
        const custom=await options.batch?.({...state,batchReads});if(custom)return custom;
        return reply({batch:{id:5,name:'Fixture batch'},files:rows.map(row=>({...row})),jobs:[],worker:true});
      }
      throw new Error('Unexpected request '+action);
    },
  });
  vm.runInContext(source.slice(0,-'init();'.length),context);
  const run=code=>vm.runInContext(code,context);
  run(`
    auth={csrf:'test-csrf',user:{id:1}};state={user:{id:1},worker:true};view='batch';batch={id:5,name:'Fixture batch'};
    renderBatch=()=>{$('#main').innerHTML=uploadIssuesHTML();};
    toast=(message,error=false)=>messages.push({message,error});
    renderFileList=()=>{};renderResultStep=()=>{};renderEditor=()=>{};updateSelection=()=>{};
    updateUsage=()=>{};worker=()=>{};updateLiveView=()=>{};renderJobSummary=()=>{};
  `);
  return {run,node,context,requests,manifests,messages,rows,prefixChecks,location,
    async upload(incoming=[file()]){context.incoming=incoming;return run('uploadFiles(incoming)');},
    get issues(){return JSON.parse(run('JSON.stringify(uploadIssues)'));},
    count(action){return requests.filter(request=>request.action===action).length;},
  };
}
(async()=>{
  const probeMessage='FFprobe is unavailable. Ask the product owner to check Processing setup.';
  const probe=harness({finish:()=>reply({error:probeMessage},503)});
  await probe.upload();
  check(probe.count('upload.finish')===1,'Validation failure never triggers an automatic finish retry');
  check(probe.count('batch')===2,'A failed finish is reconciled once before the final status refresh');
  check(probe.issues.length===1&&probe.issues[0].stage==='validation'&&probe.issues[0].fileStatus==='uploading','An uploading server row remains a validation issue');
  check(probe.issues[0].action==='upload.finish'&&probe.issues[0].status===503&&probe.issues[0].mediaId===10,'Validation error retains the exact request action, HTTP status and file id');
  check(probe.issues[0].advice.includes('transfer reached 100%')&&probe.issues[0].advice.includes('retry validation using the saved upload'),'Complete-byte validation failure gives conditional revalidation guidance');
  check(probe.manifests.length===1&&probe.manifests[0].value!==null,'Incomplete validation preserves the resume manifest');
  check(probe.node('#main').innerHTML.includes(probeMessage)&&!probe.node('#main').innerHTML.includes('interrupted upload'),'The panel preserves the actionable backend error without misclassifying it as transfer interruption');
  check(probe.node('#upload-progress').textContent==='0 uploaded; 1 need attention. See the details above.'&&!probe.run('uploading'),'Failed validation leaves the upload controls available and an accurate summary');
  const diagnosticWrites=probe.node('#upload-issues').htmlWrites;await probe.run('refreshBatch()');
  check(probe.node('#upload-issues').htmlWrites===diagnosticWrites,'Polling does not rebuild unchanged request details and collapse an open diagnostic');

  const ready=harness({finish:row=>{Object.assign(row,{status:'ready',kind:'video'});return reply({error:'Automatic processing could not start.'},500);}});
  await ready.upload();
  check(ready.run('checked.has(10)&&step===3')&&ready.node('#upload-progress').textContent.startsWith('1 files uploaded.'),'A ready row after a failed finish is counted as a successful upload');
  check(ready.issues.length===1&&ready.issues[0].stage==='processing'&&ready.issues[0].advice.includes('Process all files')&&ready.issues[0].advice.includes('Do not upload another copy'),'A committed file offers the existing processing action without re-upload advice');
  check(ready.manifests.some(item=>item.id===10&&item.value===null)&&ready.count('upload.start')===1&&ready.count('upload.finish')===1,'A committed upload clears its manifest and is not recreated or finalized again');
  ready.rows[0].status='queued';await ready.run('refreshBatch()');
  check(ready.issues.length===0&&ready.node('#upload-issues').innerHTML==='','A later successful processing transition clears the old processing warning');

  const deferred=harness({finish:row=>{Object.assign(row,{status:'ready',kind:'video',auto_wait_until:'2026-12-04 00:00:00'});throw new Error('Connection lost after quota deferral');}});
  await deferred.upload();
  check(deferred.issues.length===0&&deferred.run('checked.has(10)&&step===3')&&deferred.manifests.at(-1).value===null,'A saved file waiting for allowance remains uploaded without suggesting an unavailable processing button');

  ready.context.otherSnapshot={batch:{id:6,name:'Another batch'},files:[],jobs:[],worker:true};
  await ready.run('refreshBatch(otherSnapshot)');
  check(ready.run('batch.id===5&&files.length===1'),'A reconciliation snapshot cannot replace a different current batch');

  for(const status of ['queued','processing','done']){
    const confirmed=harness({finish:row=>{Object.assign(row,{status,kind:'video'});throw new Error('Failed to fetch');}});
    await confirmed.upload();
    check(confirmed.issues.length===0&&confirmed.run('checked.has(10)&&step===3'),'A lost response with saved status '+status+' stays successful');
    check(confirmed.manifests.at(-1).value===null&&confirmed.count('upload.finish')===1,'Saved status '+status+' removes the resume record without repeating finish');
  }

  const refreshFailure=harness({batch:()=>reply({error:'Status service unavailable.'},503)});
  await refreshFailure.upload();
  check(refreshFailure.run('checked.has(10)&&step===3&&!uploading')&&refreshFailure.manifests.at(-1).value===null,'Status refresh failures cannot undo a successful finish or retain an obsolete manifest');
  check(refreshFailure.issues.length===1&&refreshFailure.issues[0].stage==='status'&&refreshFailure.issues[0].action==='batch','Repeated refresh errors produce one distinct batch status issue');
  check(refreshFailure.issues[0].advice.includes('completed uploads are saved')&&!refreshFailure.node('#upload-progress').textContent.includes('need attention'),'A refresh failure does not increment the failed-file count');
  check(refreshFailure.count('upload.start')===1&&refreshFailure.count('upload.finish')===1,'A refresh error never retries upload mutations');

  const transientRefresh=harness({batch:({batchReads})=>batchReads===1?reply({error:'Temporary status error.'},503):null});
  await transientRefresh.upload();
  check(transientRefresh.issues.length===0&&transientRefresh.run('checked.has(10)'),'A successful final refresh clears a transient status warning without changing upload success');

  const unknown=harness({finish:()=>{throw new Error('Connection lost');},batch:()=>reply({error:'Status unavailable.'},503)});
  await unknown.upload();
  const unknownValidation=unknown.issues.find(issue=>issue.stage==='validation');
  check(unknownValidation&&unknownValidation.action==='upload.finish'&&unknownValidation.status===0&&!unknownValidation.fileStatus,'An ambiguous finish retains the original failing request instead of the reconciliation error');
  check(unknownValidation.advice.includes('before selecting it again to avoid creating another copy')&&!unknownValidation.advice.includes('retry validation'),'Unconfirmed server state advises checking the batch before repeating any upload');
  check(!unknown.manifests.some(item=>item.value===null)&&unknown.count('upload.finish')===1,'An unconfirmed finish preserves recovery information without automatic retry');

  const transfer=harness({chunk:()=>reply({error:'Upload storage is temporarily unavailable.'},503)});
  await transfer.upload();
  check(transfer.count('upload.chunk')===3&&transfer.count('upload.offset')===2&&transfer.count('upload.finish')===0,'Transfer failures retain the existing bounded chunk/offset recovery and never reach validation');
  check(transfer.issues[0].stage==='transfer'&&transfer.issues[0].action==='upload.chunk'&&transfer.issues[0].status===503,'Transfer errors retain chunk-specific metadata');
  check(transfer.issues[0].advice.includes('If the file is still uploading')&&transfer.issues[0].advice.includes('last saved position')&&!transfer.issues[0].advice.includes('100%'),'Resuming is recommended only conditionally for incomplete transfers');

  const unreadable=harness({chunk:()=>({ok:false,status:502,json:async()=>{throw new Error('Bad JSON');}})});
  await unreadable.upload();
  check(unreadable.issues[0].status===502&&unreadable.issues[0].action==='upload.chunk','An unreadable chunk response preserves its HTTP status for diagnosis');

  const start=harness({start:()=>reply({error:'Storage allowance is full.'},400)});
  await start.upload();
  check(start.issues[0].stage==='start'&&!start.issues[0].mediaId&&start.count('upload.chunk')===0,'A rejected start is reported before any file transfer or file id');
  check(start.issues[0].advice.includes('File transfer did not start')&&!start.issues[0].advice.includes('resume'),'Rejected upload creation does not claim an interrupted transfer');

  const resumed=harness({initialOffset:256});await resumed.upload();
  check(resumed.prefixChecks.length===1&&resumed.count('upload.chunk')===0&&resumed.count('upload.finish')===1,'A fully saved upload verifies its prefix and retries validation without transferring bytes again');
  check(resumed.manifests.at(-1).value===null&&resumed.run('checked.has(10)'),'Successful revalidation clears recovery information');

  const mixed=harness({finish:row=>row.name==='bad.mp4'?reply({error:'Video validation unavailable.'},503):null});
  await mixed.upload([file('good.mp4'),file('bad.mp4')]);
  check(mixed.node('#upload-progress').textContent==='1 uploaded; 1 need attention. See the details above.'&&mixed.run('checked.size===1&&checked.has(10)'),'Mixed batches retain separate successful and incomplete outcomes');
  check(mixed.manifests.some(item=>item.id===10&&item.value===null)&&!mixed.manifests.some(item=>item.id===11&&item.value===null),'Only confirmed uploads have their manifests removed');

  const escaped=harness({finish:()=>reply({error:'Invalid <script>alert(1)</script> media.'},503)});
  await escaped.upload([file('<img onerror=alert(1)>.mp4')]);
  check(!escaped.node('#main').innerHTML.includes('<script>')&&!escaped.node('#main').innerHTML.includes('<img onerror')&&escaped.node('#main').innerHTML.includes('&lt;script&gt;'),'File names and server error messages remain escaped in the diagnostic panel');

  const prepare=harness();await prepare.upload([{name:'large.mp4',size:2147483649}]);
  check(prepare.issues[0].stage==='prepare'&&prepare.count('upload.start')===0&&prepare.manifests.length===0,'Client size validation neither creates nor labels a resumable upload');

  const auth=harness({finish:()=>reply({error:'Replace your temporary password.'},428)});
  await assert.rejects(()=>auth.upload(),error=>error.status===428&&error.action==='upload.finish');checks++;
  check(auth.run('auth.password_change_required&&auth.user.password_change_required&&!uploading'),'Password-change errors preserve authentication routing and release the upload lock');

  const http=harness({batch:()=>({ok:false,status:502,json:async()=>{throw new Error('HTML response');}})});
  await assert.rejects(()=>http.run('api("batch",undefined,"&id=5")'),error=>error.status===502&&error.action==='batch'&&error.endpoint==='product-api.php');checks++;
  console.log('PASS '+checks+' upload error/recovery checks (VM API/DOM doubles; no PHP or browser execution).');
})().catch(error=>{console.error(error);process.exitCode=1;});
