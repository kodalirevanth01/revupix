'use strict';
// Runs shipped browser functions with deterministic DOM and API doubles.
// This verifies client contracts, not PHP execution or browser layout.
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'..');
let checks=0;
function check(value,label){assert.ok(value,label);checks++;}
const escape=value=>String(value??'').replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
const decode=value=>String(value??'').replaceAll('&quot;','"').replaceAll('&#39;',"'").replaceAll('&lt;','<').replaceAll('&gt;','>').replaceAll('&amp;','&');
function themeHarness({siteDefault='midnight',stored=null,denied=false}={}){
  const events={},documentEvents={},storage=new Map(),writes=[],pickers=[],selects=[];let mutation;
  if(stored!==null)storage.set('revupix.theme',stored);
  const meta={content:siteDefault};
  const document={readyState:'loading',documentElement:{dataset:{},style:{}},body:{},head:{append(){}},
    querySelector:selector=>selector==='meta[name="revupix-default-theme"]'?meta:null,
    querySelectorAll:selector=>selector==='[data-theme-picker]'?pickers:selector==='[data-theme-select]'?selects:[],
    addEventListener:(event,callback)=>documentEvents[event]=callback,createElement:()=>({})};
  const window={localStorage:{getItem:key=>{if(denied)throw Error('Storage denied');return storage.get(key)||null;},setItem:(key,value)=>{if(denied)throw Error('Storage denied');storage.set(key,value);writes.push({key,value});},removeItem:key=>{if(denied)throw Error('Storage denied');storage.delete(key);writes.push({key,removed:true});}},addEventListener:(event,callback)=>events[event]=callback,dispatchEvent(){},requestAnimationFrame:callback=>callback()};
  const context=vm.createContext({window,document,setTimeout:callback=>callback(),CustomEvent:class{constructor(type,options){this.type=type;this.detail=options.detail;}},MutationObserver:class{constructor(callback){mutation=callback;}observe(){}}});
  function addPicker(){const picker={classList:{add(){}},querySelector:()=>picker.select||null,set innerHTML(value){this.html=value;this.select={value:'',matches:selector=>selector==='[data-theme-select]'};selects.push(this.select);},get innerHTML(){return this.html||'';}};pickers.push(picker);return picker;}
  vm.runInContext(fs.readFileSync(path.join(root,'public/assets/saas-themes.js'),'utf8'),context);
  return {theme:window.RevupixTheme,window,document,events,documentEvents,storage,writes,pickers,selects,addPicker,mutate:()=>mutation?.()};
}
function consoleHarness(){
  const nodes=new Map(),names=new Map(),requests=[],scheduled=[],windowEvents={},copied=[],dialogs=[];
  let lastModal,fixture={};
  class Element{
    constructor(id=''){this.id=id;this.isConnected=true;this.hidden=false;this.disabled=false;this.checked=false;this.value='';this.dataset={};this.listeners={};this.elements=new Map();this.type='text';this.className='';this.textContent='';}
    set innerHTML(value){this.html=value;this.elements=new Map();
      for(const match of value.matchAll(/<input\b([^>]+)>/g)){const attrs=match[1],name=/\bname="([^"]+)"/.exec(attrs)?.[1],id=/\bid="([^"]+)"/.exec(attrs)?.[1];if(!name&&!id)continue;const item=new Element(id||name);item.name=name||'';item.value=decode(/\bvalue="([^"]*)"/.exec(attrs)?.[1]||'');item.type=/\btype="([^"]+)"/.exec(attrs)?.[1]||'text';item.checked=/\bchecked\b/.test(attrs);item.required=/\brequired\b/.test(attrs);item.disabled=/\bdisabled\b/.test(attrs);item.parentElement={hidden:false};if(attrs.includes('data-credential-password'))item.credentialPassword=true;if(name){names.set(name,item);this.elements.set(name,item);}if(id)nodes.set('#'+id,item);}
      for(const match of value.matchAll(/<select\b([^>]+)>([\s\S]*?)<\/select>/g)){const name=/\bname="([^"]+)"/.exec(match[1])?.[1];if(!name)continue;const item=new Element(name);item.name=name;const options=[...match[2].matchAll(/<option\b([^>]*)>([\s\S]*?)<\/option>/g)],selected=options.find(option=>option[1].includes('selected'))||options[0];item.value=decode(selected?/\bvalue="([^"]*)"/.exec(selected[1])?.[1]||'':'');item.parentElement={hidden:false};names.set(name,item);this.elements.set(name,item);}
      for(const match of value.matchAll(/<textarea\b([^>]+)>([\s\S]*?)<\/textarea>/g)){const name=/\bname="([^"]+)"/.exec(match[1])?.[1];if(!name)continue;const item=new Element(name);item.name=name;item.value=decode(match[2]);item.parentElement={hidden:false};names.set(name,item);this.elements.set(name,item);}
      for(const match of value.matchAll(/\bid="([^"]+)"/g))if(!nodes.has('#'+match[1]))nodes.set('#'+match[1],new Element(match[1]));
      this.copyButtons=[...value.matchAll(/data-copy-credential="(\d+)"/g)].map(match=>{const item=new Element();item.dataset.copyCredential=match[1];item.textContent='Copy sign-in details';return item;});
    }
    get innerHTML(){return this.html||'';}
    querySelector(selector){if(selector.startsWith('[name=')){const key=selector.slice(6,-1).replaceAll('"','');return names.get(key)||null;}if(selector.startsWith('#'))return nodes.get(selector)||null;return null;}
    querySelectorAll(selector){if(selector==='[data-credential-password]')return [...this.elements.values()].filter(item=>item.credentialPassword);if(selector==='[data-copy-credential]')return this.copyButtons||[];
      const groups={'saas-new-org':['organization_name'],'saas-existing-org':['organization_id','org_role'],'saas-custom-password':['password'],'saas-aws-credentials':['aws_access_key_id','aws_secret_access_key','aws_session_token'],'saas-gcs-credentials':['gcs_service_account_json']};
      if(groups[this.id])return groups[this.id].map(name=>names.get(name)).filter(Boolean);return[];
    }
    setAttribute(key,value){this[key]=value;}addEventListener(event,callback){this.listeners[event]=callback;}showModal(){this.open=true;}close(){this.open=false;this.listeners.close?.();}remove(){this.removed=true;this.isConnected=false;}scrollIntoView(){}focus(){this.focused=true;}
  }
  const node=selector=>{if(!nodes.has(selector))nodes.set(selector,new Element(selector.replace(/^#/,'')));return nodes.get(selector);};
  const context=vm.createContext({
    $:node,esc:escape,studioIcon:()=>'<svg></svg>',passwordConfirmation:'<input type="password" name="confirm_password" required>',
    field:(label,name,value='',type='text',extra='')=>'<label>'+escape(label)+'<input type="'+type+'" name="'+name+'" value="'+escape(value)+'" '+extra+'></label>',
    selectField:(label,name,choices,value)=>'<label>'+escape(label)+'<select name="'+name+'">'+choices.map(([v,l])=>'<option value="'+escape(v)+'" '+(String(v)===String(value)?'selected':'')+'>'+escape(l)+'</option>').join('')+'</select></label>',
    checkbox:(label,name,checked)=>'<label><input type="checkbox" name="'+name+'" '+(checked?'checked':'')+'>'+escape(label)+'</label>',
    formValues:form=>form.values||{},toast(){},setTimeout:callback=>{scheduled.push(callback);},clearTimeout(){},
    modal:(title,body,label,callback)=>{lastModal={title,body,label,callback};node('#dialog-form').innerHTML=body;},
    api:async(action,payload)=>{requests.push({action,payload});if(fixture[action] instanceof Error)throw fixture[action];return fixture[action]??{ok:true};},
    window:{RevupixTheme:{mount(){},setPreference(){},setDefault(){}},addEventListener:(event,callback)=>windowEvents[event]=callback,removeEventListener:(event,callback)=>{if(windowEvents[event]===callback)delete windowEvents[event];}},
    document:{createElement:()=>{const dialog=new Element();dialogs.push(dialog);return dialog;},body:{append(){}}},
    navigator:{clipboard:{writeText:async value=>copied.push(value)}},location:{href:'https://example.test/nested/public/app.php#admin/saas/accounts'},URL,console,
  });
  vm.runInContext(fs.readFileSync(path.join(root,'public/assets/saas-console.js'),'utf8'),context);
  const run=source=>vm.runInContext(source,context);
  return {context,run,nodes,names,node,requests,scheduled,windowEvents,copied,dialogs,set fixture(value){fixture=value;},get modal(){return lastModal;}};
}
function passwordHarness(initialState,bootstrap={}){
  const nodes=new Map(),requests=[];let responder;
  const node=selector=>{if(!nodes.has(selector))nodes.set(selector,{dataset:{},innerHTML:'',textContent:'',disabled:false,values:{},querySelector:node,querySelectorAll:()=>[],addEventListener(event,callback){this['on'+event]=callback;},reset(){this.wasReset=true;}});return nodes.get(selector);};
  const location={href:'https://example.test/public/app.php#home',hash:'#home'};
  const window={watermarkLaunch:{files:[{name:'selected-before-sign-in.mp4'}],mediaMode:'videos'},addEventListener(){}};
  const context=vm.createContext({
    document:{querySelector:node,querySelectorAll:()=>[],title:''},window,location,URL,console,
    history:{replaceState(a,b,value){location.href=new URL(value,location.href).href;location.hash=new URL(location.href).hash;}},
    setInterval(){},setTimeout(){},clearTimeout(){},projectQuery:'',projectFilter:'all',queueSnapshot:null,
    suiteNormalizeEntry(){},suiteAfterAuth(){},
    fetch:async(url,options={})=>{const action=new URL(url,location.href).searchParams.get('action');requests.push({url,action,payload:options.body?JSON.parse(options.body):null});if(responder){const response=await responder(action,options);if(response)return response;}return {ok:true,status:200,json:async()=>action==='state'?initialState:bootstrap};},
  });
  const source=fs.readFileSync(path.join(root,'public/assets/studio.js'),'utf8').trimEnd();assert(source.endsWith('init();'));
  vm.runInContext(source.slice(0,-'init();'.length),context);
  const run=source=>vm.runInContext(source,context);run('formValues=form=>({...form.values})');
  return {context,run,node,requests,window,location,set responder(value){responder=value;}};
}
(async()=>{
  const midnight=themeHarness();check(midnight.document.documentElement.dataset.revupixTheme==='midnight','Original dark theme is the default');check(midnight.writes.length===0,'Loading a theme does not save a personal override');
  const paper=themeHarness({siteDefault:'paper'});check(paper.document.documentElement.dataset.revupixTheme==='paper','Owner light default is applied before DOM content loads');
  const saved=themeHarness({siteDefault:'paper',stored:'ivory'});check(saved.theme.getTheme()==='ivory','Saved browser preference takes precedence over owner default');check(saved.theme.setPreference('unknown')===false&&saved.theme.getTheme()==='ivory','Unknown themes are rejected');
  saved.theme.setPreference('default');check(!saved.storage.has('revupix.theme')&&saved.theme.getTheme()==='paper','Site default clears the browser override');
  saved.theme.setPreference('midnight');saved.theme.setDefault('ivory');check(saved.theme.getTheme()==='midnight','Publishing a site default preserves the personal choice');
  const p1=saved.addPicker();saved.documentEvents.DOMContentLoaded();const markup=p1.innerHTML;saved.theme.mount();check(saved.selects.length===1&&p1.innerHTML===markup,'Theme mounting is idempotent');
  const p2=saved.addPicker();saved.mutate();check(saved.selects.length===2&&p2.select.value==='midnight','Rerendered app surfaces gain a synchronized picker');
  saved.storage.set('revupix.theme','paper');saved.events.storage({key:'revupix.theme'});check(saved.document.documentElement.dataset.revupixTheme==='paper'&&saved.selects.every(select=>select.value==='paper'),'Storage events synchronize other tabs and embedded surfaces');
  p1.select.value='ivory';saved.documentEvents.change({target:p1.select});check(saved.theme.getTheme()==='ivory','Native appearance selector updates the actual theme');
  const denied=themeHarness({denied:true});denied.theme.setPreference('paper');denied.theme.mount();check(denied.theme.getTheme()==='paper'&&denied.document.documentElement.style.colorScheme==='light','Storage-denied browser keeps a working page-local theme');
  check(themeHarness({stored:'<script>bad</script>'}).theme.getTheme()==='midnight','Unrecognized persisted theme cannot inject markup');

  const h=consoleHarness();
  const data={is_owner:true,settings:{smtp_password:'DO_NOT_RENDER_SECRET',stripe_secret:'DO_NOT_RENDER_SECRET',razorpay_secret:'DO_NOT_RENDER_SECRET',smtp_provider:'custom',smtp_port:587,smtp_host:'smtp.example.test',mail_mode:'smtp',public_url:'https://example.test/public'},accounts:[{id:1,name:'Owner',email:'owner@example.test',is_owner:true,active:1},{id:2,name:'Creator <script>bad()</script>',email:'creator@example.test',active:1},{id:3,name:'Member',email:'member@example.test',active:1,org_id:5,organization_name:'Studio',org_role:'member',force_password_change:1}],organizations:[{id:5,name:'Studio',owner_name:'Member',member_count:1,seat_limit:5}],grants:[{id:7,target_type:'organization',target_id:5,target_name:'Studio',unlimited:false,video_limit:6000,seats:5,concurrency_limit:2,storage_gb:20,status:'active',expires_at:null,reason:'Validation access'}],cloud:{provider:'local',profiles:[{id:2,name:'New S3',provider:'s3',bucket:'private-bucket',region:'ap-south-1',credentials_set:true,verified_at:null}],queue:{failed:0},recent:[]},theme:{default:'ivory'},runtime:{paths:{ffmpeg:'/usr/bin/ffmpeg'},capacity:{cleanup_workers:3,brand_workers:2,encoder_threads:6},checks:{ffmpeg:{ready:true,label:'FFmpeg rendering'}}},limits:{max_seats:1000,max_concurrency:16},demo:{initialized:false}};
  h.context.fixtureData=data;h.run('saasConsoleData=fixtureData');
  const email=h.run('saasEmailView(fixtureData)'),payments=h.run('saasPaymentsView(fixtureData)');check(!email.includes('DO_NOT_RENDER_SECRET')&&!payments.includes('DO_NOT_RENDER_SECRET'),'Stored secret values never enter rendered email or payment markup');check(email.includes('Remove saved credential')&&email.includes('autocomplete="new-password"'),'Configured credentials can be explicitly replaced or removed');
  const accounts=h.run('saasAccountsView(fixtureData)');check(accounts.includes('&lt;script&gt;bad()&lt;/script&gt;')&&!accounts.includes('<script>bad'),'Account names are escaped');check(accounts.includes('data-target="organization" data-id="5">Team access'),'Organization members receive grants through their organization');check(accounts.includes('Password change required'),'Temporary-password state is visible in accounts');
  const access=h.run('saasAccessView(fixtureData)');check(access.includes('6,000 videos / month')&&access.includes('No expiry')&&access.includes('20 GB per member'),'Finite allowance, shared period, expiry and per-member storage are accurately presented');check(access.includes('data-saas="revoke-grant" data-id="7"'),'Only active grants expose revoke');
  data.grants[0].status='expired';check(!h.run('saasAccessView(fixtureData)').includes('data-saas="revoke-grant"'),'Expired grants do not expose an active revoke action');data.grants[0].status='active';
  const storage=h.run('saasStorageView(fixtureData)');check(storage.includes('disabled title="Test this connection before activation"'),'An untested cloud profile cannot be activated from the UI');check(storage.includes('No cloud transfer activity yet'),'Empty transfer state does not invent activity');
  const runtime=h.run('saasRuntimeView(fixtureData)');check(runtime.includes('name="cleanup_workers" value="3"')&&runtime.includes('name="encoder_threads" value="6"'),'Actual runtime capacity is shown');check(runtime.includes('does not install the program'),'Runtime path controls do not claim to install missing binaries');
  check(h.run('saasAppearanceView(fixtureData)').includes('name="saas_theme" value="ivory" checked'),'Owner appearance form selects actual published default');
  h.context.settingsForm={dataset:{saasSettings:'payments'},values:{billing_stripe:true,stripe_secret:'',stripe_webhook:'replacement','clear__razorpay_secret':true,'clear__stripe_secret':false}};
  const payload=h.run('saasSettingsPayload(settingsForm)');check(!Object.hasOwn(payload.settings,'stripe_secret')&&payload.settings.stripe_webhook==='replacement'&&payload.clear_secrets[0]==='razorpay_secret','Saving preserves blank secrets and separates explicit removal');
  h.context.settingsForm.values['clear__stripe_webhook']=true;assert.throws(()=>h.run('saasSettingsPayload(settingsForm)'),/either a replacement or removal/);checks++;
  h.fixture={'admin.saas.state':data};await h.run('renderSaasConsole("email")');check(h.node('#admin-body').innerHTML.includes('Email delivery'),'Console loads owner state through the scoped API');
  h.fixture={'admin.saas.state':{is_owner:false}};await h.run('renderSaasConsole("accounts")');check(h.node('#admin-body').innerHTML.includes('Only the product owner')&&!h.node('#admin-body').innerHTML.includes('data-saas="create-account"'),'Nonowners receive no owner controls');
  h.fixture={'admin.saas.email.test':{message:'SMTP accepted test'}};h.run('saasConsoleData=fixtureData');h.node('[name="saas_test_recipient"]').value='sender';await h.run('saasAction("test-email",{})');await h.modal.callback({confirm_password:'test-only'});check(h.requests.at(-1).action==='admin.saas.email.test'&&h.requests.at(-1).payload.destination==='sender','Email test uses the chosen saved recipient and owner API');
  // Isolate modal callback contracts from subsequent page rerendering.
  h.run('renderSaasConsole=async function(){}');h.run('saasCreateAccount()');
  h.names.get('workspace_type').value='organization';h.names.get('workspace_type').onchange();check(h.names.get('organization_name').required&&!h.names.get('organization_name').disabled&&h.names.get('organization_id').disabled,'Creating an organization requires a new name and excludes existing-org fields');
  h.names.get('workspace_type').value='member';h.names.get('workspace_type').onchange();check(h.names.get('organization_name').disabled&&!h.names.get('organization_id').disabled,'Adding a member selects an existing organization only');
  h.names.get('password_mode').value='custom';h.names.get('password_mode').onchange();check(h.names.get('password').required&&!h.names.get('password').disabled,'Custom passwords are required only in custom mode');
  h.names.get('password_mode').value='generate';h.names.get('password_mode').onchange();check(!h.names.get('password').required&&h.names.get('password').disabled,'Generated passwords do not submit an unused custom password');
  h.fixture={'admin.saas.account.create':{ok:true,credentials:{email:'new@example.test',password:'NewTemporaryValue',login_url:'https://example.test/public/app.php',must_change_password:true}}};await h.modal.callback({name:'New member',email:'new@example.test',workspace_type:'member',organization_id:'5',org_role:'member',password_mode:'generate',verified:false,confirm_password:'test-only'});check(h.requests.at(-1).action==='admin.saas.account.create'&&h.requests.at(-1).payload.organization_id==='5'&&h.requests.at(-1).payload.password_mode==='generate','Account creation sends the selected workspace and password mode');
  h.run('saasGrantAccess("organization",5)');check(h.modal.body.includes('max="16"')&&h.modal.body.includes('max="1000"'),'Grant form respects configured concurrency and seat bounds');
  h.names.get('allowance_mode').value='unlimited';h.names.get('allowance_mode').onchange();check(h.names.get('video_limit').disabled&&!h.names.get('video_limit').required,'Unlimited access removes the finite allowance requirement');
  await h.modal.callback({target:'organization',id:'5',allowance_mode:'unlimited',video_limit:'5000',seats:'5',concurrency:'3',storage_gb:'25',days:'0',max_video_seconds:'3600',max_video_dimension:'3840',reason:'Validation',confirm_password:'test-only'});const grant=h.requests.at(-1);check(grant.action==='admin.saas.grant.create'&&grant.payload.unlimited===true&&!Object.hasOwn(grant.payload,'video_limit')&&grant.payload.days===0&&grant.payload.id===5,'Unlimited grant payload carries numeric bounds and explicit no-expiry without a misleading finite limit');
  h.run('saasRevokeGrant(7)');await h.modal.callback({reason:'Validation completed',confirm_password:'test-only'});check(h.requests.at(-1).action==='admin.saas.grant.revoke'&&h.requests.at(-1).payload.grant_id===7,'Grant revocation sends the actual grant record and reason');
  h.run('saasEditStorage(null)');check(!h.node('#saas-aws-credentials').hidden&&h.node('#saas-gcs-credentials').hidden,'S3 form only enables AWS credentials');h.names.get('provider').value='gcs';h.names.get('provider').onchange();check(h.names.get('aws_secret_access_key').disabled&&!h.names.get('gcs_service_account_json').disabled&&!h.names.get('region').required,'Google Cloud form excludes AWS credentials and region');
  await h.modal.callback({provider:'gcs',name:'Private media',bucket:'private-media',gcs_service_account_json:'test-only-json',confirm_password:'test-only'});check(h.requests.at(-1).action==='admin.saas.cloud.save'&&h.requests.at(-1).payload.activate===false,'Saving a cloud profile does not activate it before testing');
  h.context.credentials=[{email:'copy@example.test',password:'TemporarySecret!123',login_url:'app.php#login',must_change_password:true}];h.run('saasShowCredentials(credentials,"Ready")');const dialog=h.dialogs.at(-1);check(dialog.open&&dialog.querySelectorAll('[data-credential-password]')[0].type==='password','New credentials are displayed once with password initially concealed');await dialog.copyButtons[0].onclick();check(h.copied[0].includes('TemporarySecret!123')&&h.copied[0].includes('Choose a new password'),'Copy action includes actual one-time credentials and first-login instruction');check(h.copied[0].includes('https://example.test/nested/public/app.php#login'),'Relative credential links resolve correctly for nested installations');check(!h.run('JSON.stringify(saasConsoleData)').includes('TemporarySecret'),'One-time passwords never enter persistent console state');
  h.windowEvents.hashchange();check(dialog.removed&&h.context.credentials[0].password===''&&!h.windowEvents.hashchange,'Navigation closes the credentials display and clears plaintext references');

  const forced=passwordHarness({user:{id:7,email:'temporary@example.test',password_change_required:true},csrf:'csrf-test',password_change_required:true});
  await forced.run('init()');check(forced.node('#app').innerHTML.includes('Replace your temporary password')&&forced.requests.length===1&&forced.requests[0].action==='state','Temporary-password routing stops before full bootstrap');check(forced.window.watermarkLaunch.files.length===1&&!forced.requests.some(request=>request.action==='batch.create'||request.action.startsWith('upload.')),'Selected files remain pending until the temporary password is replaced');
  const temporaryForm=forced.node('#temporary-password-form');temporaryForm.values={email:'temporary@example.test',current_password:'InitialTemporary!123',password:'NewPrivatePassword!123',confirmation:'DifferentPassword!123',mfa_code:''};
  const beforeMismatch=forced.requests.length;await temporaryForm.onsubmit({preventDefault(){},currentTarget:temporaryForm});check(forced.requests.length===beforeMismatch&&forced.node('#temporary-password-error').textContent.includes('do not match'),'Mismatched password confirmation prevents every request');check(!forced.node('button[type=submit]').disabled&&!forced.node('#temporary-sign-out').disabled,'Password validation errors restore both controls');
  temporaryForm.values.password=temporaryForm.values.current_password;temporaryForm.values.confirmation=temporaryForm.values.current_password;await temporaryForm.onsubmit({preventDefault(){},currentTarget:temporaryForm});check(forced.requests.length===beforeMismatch&&forced.node('#temporary-password-error').textContent.includes('differs'),'Reusing the temporary password is rejected before submission');
  temporaryForm.values.password='NewPrivatePassword!123';temporaryForm.values.confirmation='NewPrivatePassword!123';temporaryForm.values.mfa_code='123456';forced.run('let passwordReinitializations=0;init=async()=>{passwordReinitializations++}');
  let finishPassword;forced.responder=action=>action==='account.password'?new Promise(resolve=>finishPassword=()=>resolve({ok:true,status:200,json:async()=>({ok:true,sign_in_required:true,csrf:'new-csrf'})})):null;
  const pendingSave=temporaryForm.onsubmit({preventDefault(){},currentTarget:temporaryForm});await Promise.resolve();check(forced.node('button[type=submit]').disabled&&forced.node('#temporary-sign-out').disabled,'Submitting a password disables sign-out to prevent concurrent form replacement');finishPassword();await pendingSave;
  const passwordCall=forced.requests.find(request=>request.action==='account.password');check(passwordCall.payload.current_password==='InitialTemporary!123'&&passwordCall.payload.password==='NewPrivatePassword!123'&&passwordCall.payload.mfa_code==='123456'&&!Object.hasOwn(passwordCall.payload,'confirmation')&&!Object.hasOwn(passwordCall.payload,'email'),'Forced password change sends current/new password and optional MFA only');check(forced.location.hash==='#login'&&forced.run('state===null&&!auth.user&&passwordReinitializations===1')&&temporaryForm.wasReset,'Password success clears authenticated state and returns to sign-in');check(forced.window.watermarkLaunch.files[0].name==='selected-before-sign-in.mp4','File selection survives password replacement and the sign-in redirect');
  const bootstrapForced=passwordHarness({user:{id:8,email:'other@example.test'},csrf:'csrf-test'},{user:{id:8,password_change_required:true},password_change_required:true});await bootstrapForced.run('init()');check(bootstrapForced.requests.map(request=>request.action).join(',')==='state,bootstrap'&&bootstrapForced.node('#app').innerHTML.includes('Replace your temporary password'),'A bootstrap-level forced-password flag blocks shell and upload initialization');
  const blocked=passwordHarness({user:{id:9,email:'blocked@example.test'}});blocked.run('auth={user:{id:9,email:"blocked@example.test"},csrf:"csrf-test"}');blocked.responder=action=>action==='restricted'?{ok:false,status:428,json:async()=>({error:'Change your temporary password.'})}:null;await blocked.run('act(()=>api("restricted"))');check(blocked.run('auth.password_change_required&&auth.user.password_change_required')&&blocked.node('#app').innerHTML.includes('Replace your temporary password'),'A 428 response transitions a guarded action to temporary-password setup');

  const landing=fs.readFileSync(path.join(root,'public/index.php'),'utf8'),site=fs.readFileSync(path.join(root,'public/assets/site.js'),'utf8');
  check(['teams','delivery','features','pricing','workflow','landing-files','creator-dialog','demo-slider'].every(id=>landing.includes('id="'+id+'"')),'Redesigned landing keeps all core upload, preview and product sections');
  check(site.includes('window.watermarkLaunch={files:nextFiles')&&site.includes("'workspaces','saas-console'"),'Landing handoff preserves selected File objects and loads the owner console');
  check(site===fs.readFileSync(path.join(root,'public/site.js'),'utf8'),'Canonical and compatibility landing scripts stay synchronized');
  console.log('PASS '+checks+' SaaS frontend contract checks (VM doubles; no PHP or visual browser execution).');
})().catch(error=>{console.error(error);process.exitCode=1;});
