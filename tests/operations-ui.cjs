'use strict';
// Exercises shipped UI functions with deterministic API/DOM doubles, without a browser or database.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const nodes = new Map();
const handlers = new Map();
const calls = [];
const nodesFor = selector => {
  if (!nodes.has(selector)) nodes.set(selector,{innerHTML:'',textContent:'',value:'',isConnected:true,hidden:false,setAttribute(){},addEventListener(){}});
  return nodes.get(selector);
};
const engines = {summary:'partial',cleanup:{online:false,last_seen:null},branding:{online:true,last_seen:'2026-12-02 12:00:00'},supervisor:{online:true},paused:false};
const user = {id:1,name:'Test owner',role:'admin'};
const state = {user,account:{is_owner:true},worker:false};
const operations = {
  worker:false,engines,policies:{queue_paused:false,worker_threads:4,minimum_free_gb:1,job_retry_limit:2,job_retry_delay:30,abandoned_upload_hours:72,unfinished_media_days:14,temporary_file_hours:48,backup_keep:5,backup_days:30},
  queue:{waiting:2,running:1},brand:{online:true,queued:3,processing:2,completed_today:4},
  timing:{completed:6,average_seconds:12},disk:{uploads:{bytes:500,files:2,available:true},outputs:{bytes:100,files:1,available:true}},disk_free:null,disk_total:null,
  runtime:{ffmpeg:{ready:false,label:'FFmpeg rendering'},captions:{ready:false,optional:true,label:'Speech model'}},customers:[],recent_failures:[],support_open:0,email_failed:0,checked_at:'2026-12-02 12:00:00'
};
const fixtures = {
  'admin.operations':operations,
  notifications:{items:[],unread:0,engines},
  support:{tickets:[]},
  admin:{users:[user,{id:2}],organizations:[{id:3}],plans:[{active:1}],audit:[],settings:{}},
  'admin.release':{checks:{database:{ready:true,label:'Database'},worker:{ready:false,label:'Cleanup worker'},captions:{ready:false,label:'Captions model',optional:true}}},
  catalog:{features:[{title:'Cleanup',description:'Images and videos',group:'Remove & repair',route:'#home',availability:'Included'},{title:'Teams',description:'Shared work',group:'Deliver & collaborate',route:'#team',availability:'Included'},{title:'Operations',description:'Host controls',group:'Administration',route:'#operations',availability:'Administrator'}]}
};
const context = vm.createContext({
  state,auth:{user},view:'operations',location:{hash:'#operations'},document:{addEventListener(){}},window:{},
  $:nodesFor,$$:()=>[],on:(selector,event,callback)=>handlers.set(selector+':'+event,callback),
  api:async(action,data)=>{calls.push({action,data});if(!(action in fixtures))throw new Error('Unexpected API: '+action);return fixtures[action];},
  esc:v=>String(v??'').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;'),
  number:n=>Number(n||0).toLocaleString(),bytes:n=>Number(n||0)+' bytes',niceDate:v=>v||'',money:(n,c)=>c+' '+n,
  heading:(title,description,actions='')=>`<h1>${title}</h1>${description}${actions}`,
  field:(label,name,value='',type='text',extra='')=>`<label>${label}<input name="${name}" value="${value}" type="${type}" ${extra}></label>`,
  checkbox:(label,name,value)=>`<label>${label}<input type="checkbox" name="${name}" ${value?'checked':''}></label>`,
  selectField:()=>'',studioIcon:()=>'<svg></svg>',passwordConfirmation:'<input name="confirm_password">',
  worker:(online,health)=>calls.push({action:'worker-ui',online,health}),formValues:form=>form.values,
  toast(){},modal:(...args)=>context.lastModal=args,act:callback=>callback()
});
for (const file of ['pages.js','experience.js','admin.js','suite.js']) vm.runInContext(fs.readFileSync(path.join(__dirname,'../public/assets',file),'utf8'),context);
const run = code => vm.runInContext(code,context);
(async()=>{
  await run('renderOperations()');
  const markup=nodesFor('#main').innerHTML;
  assert.match(markup,/Cleanup engine/);assert.match(markup,/Branding engine/);assert.match(markup,/Worker supervisor/);
  assert.match(markup,/In queue<\/span><strong>5/);assert.match(markup,/Completed · 24 hours<\/span><strong>10/);
  assert.match(markup,/Host free space<\/span><strong>Unavailable/);
  assert.match(markup,/1 hosting requirements need attention/);
  assert.match(markup,/No failed cleanup jobs recorded/);assert.match(markup,/Activity will appear after the first render/);
  assert.equal(calls.find(call=>call.action==='worker-ui').health,engines,'Header and page must use one engine snapshot');
  assert.ok(handlers.has('#operations-settings:submit'));assert.ok(handlers.has('#cleanup-now:click'));
  operations.policies.queue_paused=true;
  await run('renderOperations()');assert.match(nodesFor('#main').innerHTML,/Processing is paused/);
  await run('refreshExperience()');assert.equal(state.engines,engines);
  context.location.hash='#support';context.view='support';
  await run('renderSupport()');
  assert.match(nodesFor('#main').innerHTML,/Manage your team/);assert.match(nodesFor('#support-results').innerHTML,/No open conversations yet/);
  fixtures.support.tickets=[{id:2,subject:'<img src=x onerror=alert(1)>',category:'account',status:'open',updated_at:'2026-12-02 12:00:00'}];
  await run('renderSupport()');assert.match(nodesFor('#support-results').innerHTML,/&lt;img/);assert.doesNotMatch(nodesFor('#support-results').innerHTML,/<img src=x/);
  nodesFor('#support-filter').value='closed';handlers.get('#support-filter:change')();assert.match(nodesFor('#support-results').innerHTML,/No matching requests/);
  context.location.hash='#admin/overview';
  await run('renderAdmin()');assert.match(nodesFor('#admin-body').innerHTML,/Make the studio ready/);assert.match(nodesFor('#admin-body').innerHTML,/1<span> \/ 2/);assert.match(nodesFor('#admin-body').innerHTML,/#admin\/plans/);
  context.location.hash='#tools';context.view='tools';
  await run('renderSuiteTools()');assert.match(nodesFor('#tool-count').textContent,/3 tools/);
  state.user.role='user';await run('renderSuiteTools()');assert.match(nodesFor('#tool-count').textContent,/2 tools/);assert.doesNotMatch(nodesFor('#tool-grid').innerHTML,/href="#operations"/);
  nodesFor('#tool-search').value='teams';handlers.get('#tool-search:input')();assert.match(nodesFor('#tool-count').textContent,/1 tool/);assert.match(nodesFor('#tool-grid').innerHTML,/#team/);
  console.log('PASS operations/support/admin/tools UI contracts: shared engine state, real counts, unavailable disk, paused queue, empty states, escaped requests, filters, launch setup and role-filtered catalogue.');
})().catch(error=>{console.error(error);process.exitCode=1;});
