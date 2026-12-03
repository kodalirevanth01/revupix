'use strict';
const $=(s,r=document)=>r.querySelector(s), $$=(s,r=document)=>[...r.querySelectorAll(s)];
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const bytes=v=>v>=1073741824?(v/1073741824).toFixed(1)+' GB':v>=1048576?(v/1048576).toFixed(1)+' MB':Math.round(v/1024)+' KB';
const number=v=>Number(v||0).toLocaleString();
const money=(minor,currency='INR')=>new Intl.NumberFormat(undefined,{style:'currency',currency,minimumFractionDigits:0}).format(minor/100);
const niceDate=v=>v?new Date(v.replace(' ','T')+'Z').toLocaleString():'';
let auth={csrf:''}, state=null, view='home', batch=null, files=[], jobs=[], selected=null, checked=new Set(), areas=[], options={}, activeArea=0, step=1, dirty=false, uploading=false, polling=false, routeHash='', toastTimer, comparison='original';
const defaultOptions={quality:'high',resolution:'source',audio:'preserve',mode:'standard',suffix:'_cleaned',filename_pattern:'{original}{suffix}',tracking:false,repair_playback:false,repair_audio:false,audio_offset_ms:0,reduce_flicker:false,stabilize_cleanup:false};
function requestError(message,endpoint,action,status=0){
  const error=new Error(message);error.endpoint=endpoint;error.action=action;error.status=Number(status)||0;return error;
}
async function request(endpoint,action,data,query=''){
  let response;try{response=await fetch(endpoint+'?action='+encodeURIComponent(action)+query,data===undefined?{}:{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':auth.csrf},body:JSON.stringify(data)});}catch(error){throw requestError(error.message||'The server could not be reached.',endpoint,action);}
  let body;try{body=await response.json();}catch{throw requestError('The server returned an unreadable response. Check the server log.',endpoint,action,response.status);}
  if(body.csrf)auth.csrf=body.csrf;
  if(body.upgrade_required){location.assign('upgrade.php');throw requestError('An application update is required. Opening the update page…',endpoint,action,response.status);}
  if(response.status===428){auth.password_change_required=true;if(auth.user)auth.user.password_change_required=true;}
  if(!response.ok)throw requestError(body.error||'Request failed.',endpoint,action,response.status);return body;
}
const api=(action,data,query='')=>request('product-api.php',action,data,query);
const legacy=(action,data,query='')=>request('api.php',action,data,query);
function on(s,event,fn){const el=$(s);if(el)el.addEventListener(event,fn);}
function toast(message,error=false){const el=$('#toast');el.textContent=message;el.className='show'+(error?' error':'');clearTimeout(toastTimer);toastTimer=setTimeout(()=>el.className='',7000);}
async function act(fn){try{await fn();}catch(e){toast(e.message,true);if(e.status===401)await init();else if(e.status===428)renderTemporaryPassword();}}
function formValues(form){const data=Object.fromEntries(new FormData(form));$$('input[type=checkbox][name]',form).forEach(el=>data[el.name]=el.checked);return data;}
function modal(title,body,label,callback){const dialog=$('#dialog'),form=$('#dialog-form');form.innerHTML=`<h2>${esc(title)}</h2>${body}<div class="form-error" id="dialog-error" role="alert"></div><div class="actions"><button class="primary" type="submit">${esc(label)}</button><button type="button" id="close-dialog">Cancel</button></div>`;on('#close-dialog','click',()=>dialog.close());form.onsubmit=async e=>{e.preventDefault();const button=$('button[type=submit]',form);button.disabled=true;try{await callback(formValues(form));dialog.close();}catch(error){$('#dialog-error').textContent=error.message;}finally{button.disabled=false;}};dialog.showModal();}
const passwordConfirmation={toString:()=>'<label>Your current password<input type="password" name="confirm_password" autocomplete="current-password" required></label>'+(state?.security?.enabled?'<label>Authenticator or recovery code<input name="mfa_code" autocomplete="one-time-code"><small>Required when your last second-factor verification was more than five minutes ago.</small></label>':'')};
function field(label,name,value='',type='text',extra=''){return `<label>${esc(label)}<input type="${type}" name="${name}" value="${esc(value)}" ${extra}></label>`;}
function selectField(label,name,choices,value){return `<label>${esc(label)}<select name="${name}">${choices.map(([v,l])=>`<option value="${esc(v)}" ${String(v)===String(value)?'selected':''}>${esc(l)}</option>`).join('')}</select></label>`;}
function checkbox(label,name,checked=false){return `<label class="option-row"><input type="checkbox" name="${name}" ${checked?'checked':''}>${esc(label)}</label>`;}
function heading(title,description='',actions=''){return `<div class="page-heading"><div><h1>${esc(title)}</h1>${description?`<p>${esc(description)}</p>`:''}</div><div class="actions">${actions}</div></div>`;}
function retentionNotice(){return `<div class="retention-warning">${state.retention?.grace_active ? 'Your saved videos are in their download window until '+esc(niceDate(state.retention.grace_until))+'.' : state.retention?.unlimited?'Your account has no saved-video count limit. Your storage capacity still applies.':`Your first uploaded video is removed when completed videos exceed <strong>${state.retained_videos}</strong>. Its uploaded source, cleaned result and branded exports are removed together. Download videos you want to keep.`}<div id="retention-status"></div></div>`;}

function studioProductName() {
  return $('#app')?.dataset?.productName || 'Revupix';
}
function studioLockup() {
  const logo = $('#app')?.dataset?.studioLogo || 'assets/revupix/wordmark.png';
  return `<span class="product-lockup"><img class="product-logo" src="${esc(logo)}" alt="${esc(studioProductName())}"><small>By Revuteck</small></span>`;
}
function studioWelcomeCopy() {
  return JSON.parse($('#app')?.dataset?.studioCopy || '{}');
}

function worker(online, engines = null) {
  const el = $('#worker-status');
  if (!el) return;
  const summary = engines?.summary || (online ? 'online' : 'offline');
  const labels = {online:'Processing ready',partial:'Processing limited',offline:'Processing offline',paused:'Queue paused'};
  const cleanup = typeof engines?.cleanup === 'object' ? engines.cleanup.online : engines?.cleanup;
  const branding = typeof engines?.branding === 'object' ? engines.branding.online : engines?.branding;
  const tooltip = engines ? 'Cleanup: ' + (cleanup ? 'online' : 'offline') + ' · Branding: ' + (branding ? 'online' : 'offline') + (summary === 'paused' ? ' · Processing is paused by an administrator' : '') : 'Processing service status';
  el.innerHTML = '<span class="worker ' + (summary === 'online' ? 'online' : summary === 'partial' ? 'partial' : summary === 'paused' ? 'paused' : '') + '" title="' + esc(tooltip) + '">' + esc(labels[summary] || labels.offline) + '</span>';
}
function updateUsage(){
  if(!state?.account)return;const a=state.account,host=$('#usage-summary');
  const reset=a.reset_at?new Intl.DateTimeFormat(undefined,{dateStyle:'medium',timeStyle:'short',timeZone:a.reset_timezone||'Asia/Kolkata'}).format(new Date(a.reset_at.replace(' ','T')+'Z')):'';
  const label=a.paid?(a.complimentary?'Complimentary plan':'Current billing period'):'Today';
  if(host)host.innerHTML=`<div class="usage-heading"><strong>${esc(label)} · ${esc(a.name)}</strong><a href="#billing">Plans & usage</a></div><div class="usage-counters"><div><span>Completed</span><strong>${number(a.used)}</strong></div><div><span>Credits reserved</span><strong>${number(a.reserved)}</strong></div><div><span>Remaining</span><strong>${a.remaining===null?'Unlimited':number(a.remaining)}</strong></div><div><span>${a.paid?'Period allowance':'Daily allowance'}</span><strong>${a.limit===null?'Unlimited':number(a.limit)}</strong></div></div><p>${a.paid?'Paid period ends':'Renews'} ${esc(reset)} (${esc(a.reset_timezone||'Asia/Kolkata')}). ${a.ip_remaining!==null&&(a.limit===null || a.ip_remaining<Math.max(0,a.limit-a.used-a.reserved))?'Your shared network allowance limits the remaining balance. ':''}Images and previews use no video credits.</p>`;
  const quick = $('#allowance-label');
  if (quick) quick.textContent = a.remaining === null ? 'Unlimited videos' : number(a.remaining) + ' videos left';
}
async function init(){
  try{suiteNormalizeEntry();auth=await legacy('state');if(auth.setup_mode==='owner_login'){location.replace('welcome.php');return;}if(auth.user)suiteAfterAuth();const hash=location.hash.slice(1);
    if(hash.startsWith('verify/')||hash.startsWith('reset/'))return renderTokenPage(hash);
    if(!auth.user)return renderAuth(hash==='signup'?'register':'login');
    if(auth.password_change_required||auth.user.password_change_required)return renderTemporaryPassword();
    if(state?.user?.id!==auth.user.id){projectQuery='';projectFilter='all';queueSnapshot=null;}state=await api('bootstrap');if(state.password_change_required)return renderTemporaryPassword();renderShell();
    const launch=window.watermarkLaunch;
    if(launch?.files?.length){
      if(!launch.batchId)launch.batchId=(await legacy('batch.create',{name:(launch.mediaMode==='mixed'?'Media':launch.mediaMode==='videos'?'Video':'Image')+' batch · '+new Date().toLocaleString()})).id;
      routeHash='batch/'+launch.batchId;history.replaceState(null,'','#'+routeHash);view='batch';await loadBatch(launch.batchId);
      const incoming=launch.files;launch.files=[];await uploadFiles(incoming);delete window.watermarkLaunch;
      return;
    }
    await route();
  }catch(e){$('#app').innerHTML=`<div class="loading"><h2>We couldn’t open the studio</h2><p>${esc(e.message)}</p><button id="reload">Try again</button></div>`;on('#reload','click',init);}
}
function renderTemporaryPassword() {
  history.replaceState(null,'','#account/password');
  document.title='Set your password · '+studioProductName();
  $('#app').innerHTML=`<div class="auth-layout"><section class="auth-brand"><a class="brand auth-brand-link" href="index.php">${studioLockup()}</a><div class="auth-message"><h1>Make this<br><span class="signature">your workspace.</span></h1><p>Your owner created a separate account for you. Choose a private password to finish signing in.</p></div></section><section class="auth-form-wrap"><div class="auth-form"><div class="eyebrow">First sign-in</div><h2>Replace your temporary password</h2><p>Use your temporary password once, then choose a new password of 12–72 characters. You will sign in again with your new password.</p><form id="temporary-password-form">${field('Account','email',auth.user?.email||'','email','autocomplete="username" readonly')}${field('Temporary password','current_password','','password','autocomplete="current-password" required maxlength="72"')}${field('New password','password','','password','autocomplete="new-password" required minlength="12" maxlength="72"')}${field('Confirm new password','confirmation','','password','autocomplete="new-password" required minlength="12" maxlength="72"')}<label>Authenticator or recovery code <small>Only needed if your account uses two-factor authentication and your last verification was more than five minutes ago.</small><input name="mfa_code" autocomplete="one-time-code"></label><div class="form-error" id="temporary-password-error" role="alert"></div><button class="primary" type="submit">Save password and sign in</button><button type="button" id="temporary-sign-out">Sign out</button></form></div></section></div>`;
  on('#temporary-password-form','submit',async event=>{
    event.preventDefault();const form=event.currentTarget;const button=$('button[type=submit]',form);const data=formValues(form);const signOut=$('#temporary-sign-out');button.disabled=true;if(signOut)signOut.disabled=true;
    try{
      if(data.password!==data.confirmation)throw new Error('The new passwords do not match.');
      if(data.password===data.current_password)throw new Error('Choose a password that differs from your temporary password.');
      delete data.confirmation;delete data.email;
      await api('account.password',data);form.reset();auth={csrf:auth.csrf};state=null;
      history.replaceState(null,'','#login');await init();toast('Your password is saved. Sign in with your new password.');
    }catch(error){const target=$('#temporary-password-error');if(target)target.textContent=error.message;}finally{button.disabled=false;if(signOut)signOut.disabled=false;}
  });
  on('#temporary-sign-out','click',()=>act(async()=>{await legacy('logout',{});state=null;auth={csrf:auth.csrf};history.replaceState(null,'','#login');await init();}));
}

function hostedSetupProof() {
  return `<section class="setup-proof" aria-labelledby="setup-proof-title">
    <h3 id="setup-proof-title">Verify access to your hosting</h3>
    <p>Keep this tab open. In your hosting File Manager or SFTP client, open the private <code>config</code> folder that contains <code>local.php</code>.</p>
    <p>Create an empty file with this exact name, then return here to create your administrator.</p>
    <div class="proof-filename"><code id="proof-filename">${esc(auth.setup_proof_file)}</code><button type="button" id="copy-proof">Copy filename</button></div>
    <p class="proof-expiry">The filename is valid for 30 minutes. <button type="button" id="refresh-proof">Refresh setup details</button></p>
    <p class="proof-feedback" id="proof-feedback" role="status"></p>
  </section>`;
}
function bindHostedSetup() {
  on('#copy-proof','click',async () => {
    const filename=$('#proof-filename');
    try {
      await navigator.clipboard.writeText(filename.textContent);
      $('#proof-feedback').textContent='Filename copied.';
    } catch {
      const range=document.createRange();
      range.selectNodeContents(filename);
      const selection=window.getSelection();
      selection.removeAllRanges();
      selection.addRange(range);
      $('#proof-feedback').textContent='Filename selected. Use your browser’s Copy action.';
    }
  });
  on('#refresh-proof','click',async event => {
    const button=event.currentTarget;
    button.disabled=true;
    try {
      const fresh=await legacy('state');
      if (!fresh.setup || fresh.setup_mode!=='hosted') return await init();
      const changed=auth.setup_proof_file!==fresh.setup_proof_file;
      auth=fresh;
      $('#proof-filename').textContent=auth.setup_proof_file;
      $('#auth-error').textContent='';
      $('#proof-feedback').textContent=changed?'Your previous filename expired. Create the new file shown above.':'Your current filename is still valid.';
    } catch (error) {
      $('#proof-feedback').textContent=error.message;
    } finally { button.disabled=false; }
  });
}
function setupTransportHelp() {
  if(location.protocol==='http:'){
    const secure=new URL('app.php',location.href);
    secure.protocol='https:';
    return `<p>Enable an SSL certificate for this domain in your hosting panel, then open the studio over HTTPS to create your administrator.</p><p><a href="${esc(secure.href)}">Open secure setup</a></p>`;
  }
  return '<p>Your browser is using HTTPS, but PHP is reporting an insecure connection. Ask your host to pass HTTPS through to PHP or configure the trusted reverse proxy, then refresh this page.</p>';
}
function renderAuth(mode='login'){
  const setup=auth.setup,signup=mode==='register'&&!setup;
  const welcome=studioWelcomeCopy();
  const hosted=setup&&auth.setup_mode==='hosted', insecure=setup&&auth.setup_mode==='https_required';
  const title=insecure?'Secure connection required':setup?'Create your administrator':signup?'Create your account':'Welcome back';
  document.title = (setup ? 'Set up' : signup ? 'Create an account' : 'Sign in') + ' · ' + studioProductName();
  const form=insecure?setupTransportHelp():`
    <p>${setup?'Set up the first administrator for this installation.':signup?'Get started with the free video allowance. No card required.':'Sign in to your private projects and downloads.'}</p>
    ${hosted?hostedSetupProof():''}
    <form id="auth-form">
      ${setup||signup?field('Your name','name','','text','maxlength="100" autocomplete="name" required'):''}
      ${signup ? (suiteAuthReturn.startsWith('invite/') ? '<input type="hidden" name="workspace_type" value="creator"><p class="note">Your organization invitation will open after you create your account. Use the email address that was invited.</p>' : workspaceRegistrationFields()) : ''}
      ${field('Email address','email','','email','autocomplete="username" maxlength="190" required')}
      ${field('Password','password','','password',`autocomplete="${setup||signup?'new-password':'current-password'}" ${setup||signup?'minlength="12"':''} maxlength="72" required`)}
      ${setup||signup?`<p class="note">Use 12–72 characters.${signup?' Only upload media you own or have permission to edit.':''}</p>`:''}
      <div class="form-error" id="auth-error" role="alert"></div>
      <button type="submit" class="primary">${setup?'Create administrator':signup?'Create account':'Sign in'}</button>
    </form>`;
  $('#app').innerHTML=`<div class="auth-layout"><section class="auth-brand"><a class="brand auth-brand-link" href="index.php">${studioLockup()}</a><div class="auth-message"><h1>${esc(welcome.studio_auth_title)}<br><span class="signature">${esc(welcome.studio_auth_accent)}</span></h1><p>${esc(welcome.studio_auth_description)}</p></div></section><section class="auth-form-wrap"><div class="auth-form"><div class="eyebrow">${signup?'Start creating':'Your workspace'}</div><h2>${title}</h2>${form}${!setup?`<div class="helper-links"><a href="#${signup?'login':'signup'}">${signup?'Already have an account?':'Create an account'}</a>${!signup?'<a href="#forgot" id="forgot-link">Forgot password?</a>':''}</div>`:''}<p class="note"><a href="privacy.php">Privacy & retention</a> · <a href="index.php">Product website</a></p></div></section></div>`;
  if(hosted)bindHostedSetup();
  if(signup)bindWorkspaceRegistration();
  on('#auth-form','submit',async event=>{
    event.preventDefault();
    const button=$('button[type=submit]',event.target);
    button.disabled=true;
    try {
      const data=formValues(event.target);
      if(signup)await api('register',data);
      else {
        const result=await legacy(setup?'setup':'login',data);
        if(result.mfa_required)return renderMfaLogin();
      }
      suiteAfterAuth();
      await init();
    } catch(error) {
      if(setup && error.status===409 && !(await legacy('state').catch(()=>auth)).setup)return init();
      $('#auth-error').textContent=error.message;
    } finally { button.disabled=false; }
  });
  if(auth.mfa_required){auth.mfa_required=false;renderMfaLogin();return;}
  on('#forgot-link','click',e=>{e.preventDefault();modal('Reset your password',field('Email address','email','','email','required'),'Send reset link',async data=>{const r=await api('forgot',data);toast(r.message);});});
}
function renderTokenPage(hash){const [purpose,token]=hash.split('/');document.title=(purpose==='verify'?'Verify email':'Reset password')+' · '+studioProductName();$('#app').innerHTML=`<div class="auth-form-wrap" style="min-height:100vh"><div class="auth-form"><a class="brand token-brand" href="index.php">${studioLockup()}</a><h2 style="margin-top:30px">${purpose==='verify'?'Verify your email':'Choose a new password'}</h2><form id="token-form" style="margin-top:25px">${purpose==='reset'?field('New password','password','','password','minlength="12" maxlength="72" required'):''}<div class="form-error" id="token-error"></div><button class="primary">${purpose==='verify'?'Verify email':'Reset password'}</button></form><p><a href="app.php">Back to sign in</a></p></div></div>`;on('#token-form','submit',e=>{e.preventDefault();act(async()=>{await api('account.'+purpose,{token,...formValues(e.target)});history.replaceState(null,'','#login');await init();toast(purpose==='verify'?'Email verified.':'Password reset. Please sign in.');});});}
const studioIcons = {
  home: '<path d="M3 11 12 4l9 7v9h-6v-6H9v6H3z"/>',
  brand: '<path d="M14 5H5v14h14v-9M11 13l8-8m-4 0h4v4"/>',
  library: '<rect x="3" y="6" width="15" height="13" rx="2"/><path d="M7 3h12a2 2 0 0 1 2 2v10m-11-5 4 3-4 3z"/>',
  tools: '<rect x="3" y="3" width="7" height="7" rx="1.8"/><rect x="14" y="3" width="7" height="7" rx="1.8"/><rect x="3" y="14" width="7" height="7" rx="1.8"/><rect x="14" y="14" width="7" height="7" rx="1.8"/>',
  workflows: '<circle cx="5" cy="6" r="2"/><circle cx="19" cy="6" r="2"/><circle cx="12" cy="18" r="2"/><path d="M5 8v2a3 3 0 0 0 3 3h8a3 3 0 0 0 3-3V8m-7 5v3"/>',
  team: '<circle cx="9" cy="8" r="3"/><path d="M3 19v-2a6 6 0 0 1 12 0v2m0-14a3 3 0 0 1 0 6m2 2a5 5 0 0 1 4 5"/>',
  billing: '<rect x="2" y="5" width="20" height="14" rx="3"/><path d="M2 10h20M6 15h4"/>',
  updates: '<path d="M5 16h14l-2-3V9a5 5 0 0 0-10 0v4zm5 3a2 2 0 0 0 4 0"/>',
  support: '<path d="M3 12a9 9 0 0 1 18 0v4a3 3 0 0 1-3 3h-3"/><rect x="3" y="11" width="4" height="6" rx="1.5"/><rect x="17" y="11" width="4" height="6" rx="1.5"/>',
  account: '<circle cx="12" cy="8" r="3"/><path d="M5 20v-2a7 7 0 0 1 14 0v2"/>',
  admin: '<path d="M12 2 3.5 6v6c0 4.5 5 8.5 8.5 10 3.5-1.5 8.5-5.5 8.5-10V6z"/><path d="m8.5 12 2 2 4.5-5"/>',
  ops: '<path d="M2 12h4l3-7 5 14 3-7h5"/>',
  menu: '<path d="M3 6h18M3 12h18M3 18h18"/>',
  exit: '<path d="M10 4H4v16h6m-1-8h12m-5-5 5 5-5 5"/>',
  chevron: '<path d="m9 5 7 7-7 7"/>',
  upload: '<path d="M12 16V3m-5 5 5-5 5 5M3 15v5h18v-5"/>',
  folder: '<path d="M3 7V5h7l2 3h9v12H3z"/>',
  film: '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M6 5v14m12-14v14M2 10h4m-4 4h4m12-4h4m-4 4h4"/>',
  captions: '<rect x="2" y="5" width="20" height="14" rx="3"/><path d="M6 11h3m3 0h6M6 15h6m3 0h3"/>',
  reviews: '<path d="M3 4h18v13H9l-5 4v-4H3z"/><path d="M7 9h10M7 12h6"/>'
};
function studioIcon(name) {
  return '<svg class="ui-icon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round">' + studioIcons[name] + '</svg>';
}
const studioSections = [
  ['Studio', [['home','home','Workspace'], ['brand/batch','brand','Add watermarks'], ['downloads','library','Results & downloads'], ['tools','tools','Tool library']]],
  ['Manage', [['workflows','workflows','Workflows'], ['team','team','Organization & team'], ['billing','billing','Plans & usage'], ['support','support','Support']]],
  ['Administration', [['operations','ops','Operations'], ['admin','admin','Administration']]]
];
const workspaceNames = {
  setup:'Workspace setup', invite:'Organization invitation', batch:'Batch studio', timeline:'Project timeline', recovery:'Resume uploads', privacy:'Your data', presets:'Saved presets',
  notifications:'Notifications', account:'Account', dashboard:'Brand overview', projects:'Brand projects', library:'Files & logos',
  exports:'Branded exports', 'premium/captions':'Subtitles & translation', 'premium/downloads':'Branded downloads',
  reviews:'Project reviews', knowledge:'Studio guides', 'premium/teams':'Team templates', 'premium/clients':'Client reviews'
};
function workspaceRouteTitle(hash) {
  if (hash.startsWith('brand/')) {
    const section = hash.slice(6);
    if (typeof brandWorkspaceTitle === 'function') return brandWorkspaceTitle(section);
    if (section === 'batch') return 'Add watermarks';
    if (section.startsWith('project/')) return 'Watermark editor';
    const word = section.split('/').pop();
    return workspaceNames[section] || (word ? word[0].toUpperCase() + word.slice(1) : 'Add watermarks');
  }
  const section = hash.split('/')[0] || 'home';
  const item = studioSections.flatMap(group => group[1]).find(item => item[0] === section);
  return item?.[2] || workspaceNames[section] || 'Workspace';
}
function setWorkspaceMenu(open) {
  const rail = $('#studio-rail'), toggle = $('#studio-menu');
  if (!rail || !toggle) return;
  rail.classList.toggle('open', open);
  toggle.setAttribute('aria-expanded', String(open));
  $('#studio-scrim').hidden = !open;
  if (open) $('#rail-close').focus();
}
function syncWorkspaceRoute(hash) {
  const main = $('#main');
  if (main && main.dataset.route !== hash) {
    main.dataset.route = hash;
    if (window.matchMedia && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      main.animate?.([{opacity:.65,transform:'translateY(7px)'},{opacity:1,transform:'translateY(0)'}],{duration:260,easing:'cubic-bezier(.2,.8,.2,1)'});
    }
  }
  const section = hash.split('/')[0];
  let active = section;
  if (['batch','recovery','timeline'].includes(section)) active='home';
  if (section==='brand') active = /^(exports|premium\/downloads)$/.test(hash.slice(6)) ? 'downloads' : /^(batch|projects|project\/\d+|presets|brands)$/.test(hash.slice(6)) ? 'brand/batch' : 'tools';
  if (section==='privacy') active='account';
  if (section==='setup'||section==='invite') active='team';
  $$('[data-nav]').forEach(link => {
    link.classList.toggle('active',link.dataset.nav===active);
    if (link.dataset.nav===active) link.setAttribute('aria-current','page');
    else link.removeAttribute('aria-current');
  });
  $('#page-label').textContent = workspaceRouteTitle(hash);
  document.title = workspaceRouteTitle(hash) + ' · ' + studioProductName();
  setWorkspaceMenu(false);
  const popover = $('#usage-menu');
  if (popover) popover.open = false;
}
function renderShell() {
  const role = state.account.is_owner ? 'Owner' : state.user.role === 'admin' ? 'Administrator' : state.workspace?.organization ? workspaceRole(state.workspace.organization.current_role) : 'Creator';
  const groups = state.user.role === 'admin' ? studioSections : studioSections.slice(0,2);
  const links = groups.map(([name, rows]) => `<div class="rail-group"><p>${name}</p>${rows.map(([route,icon,title]) => `<a class="nav-item" data-nav="${route}" href="#${route}">${studioIcon(icon)}<span>${title}</span></a>`).join('')}</div>`).join('');
  $('#app').innerHTML = `<div class="shell studio-shell">
    <a class="studio-skip" href="#main">Skip to content</a><button type="button" id="studio-scrim" class="studio-scrim" aria-label="Close navigation" tabindex="-1" hidden></button>
    <aside class="sidebar studio-rail" id="studio-rail" aria-label="Studio navigation">
      <div class="rail-mast"><a class="studio-wordmark" href="#home" aria-label="${esc(studioProductName())} home">${studioLockup()}</a><button type="button" class="rail-close" id="rail-close" aria-label="Close menu">×</button></div>
      <div id="rail-workspace-identity">${workspaceIdentityMarkup()}</div>
      <nav aria-label="Main navigation">${links}${state.account.is_owner?`<div class="rail-group"><p>SAAS OWNER</p><a class="nav-item" href="#admin/saas/overview">${studioIcon('admin')}<span>Owner workspace</span></a></div>`:''}</nav>
      <div class="rail-profile"><a href="#account" data-nav="account" class="profile-link"><span class="profile-initial">${esc(state.user.name.trim().slice(0,1).toUpperCase())}</span><span><strong>${esc(state.user.name)}</strong><small>${role} account</small></span></a><button type="button" id="signout" class="icon-only" aria-label="Sign out" title="Sign out">${studioIcon('exit')}</button></div>
    </aside>
    <section class="content studio-content">
      <header class="topbar studio-bar"><div class="bar-path"><button type="button" id="studio-menu" class="icon-only" aria-label="Open studio menu" aria-expanded="false" aria-controls="studio-rail">${studioIcon('menu')}</button><span class="bar-brand">Studio</span><a class="mobile-product-link" href="#home" aria-label="${esc(studioProductName())} home">${studioLockup()}</a><span class="path-divider" aria-hidden="true">/</span><span id="page-label">Workspace</span></div>
        <div class="bar-utilities"><span data-theme-picker></span><span id="worker-status"></span><details class="usage-menu" id="usage-menu"><summary><span id="allowance-label">Video usage</span></summary><div id="usage-summary" class="usage-summary" aria-label="Video usage"></div></details>
        <button type="button" id="inbox-button" class="inbox-button" aria-label="Notifications" title="Notifications">${studioIcon('updates')}<span id="notification-count" class="inbox-count" hidden></span></button></div>
      </header><main id="main" tabindex="-1"></main>
    </section></div>`;
  on('#studio-menu','click',()=>setWorkspaceMenu(!$('#studio-rail').classList.contains('open')));
  function closeMenu() { setWorkspaceMenu(false); $('#studio-menu').focus(); }
  on('#rail-close','click',closeMenu);
  on('#studio-scrim','click',closeMenu);
  on('#studio-rail','keydown',event=>{
    if (!$('#studio-rail').classList.contains('open')) return;
    if (event.key==='Escape') return closeMenu();
    if (event.key==='Tab') {
      const first=$('.studio-wordmark'), last=$('#signout');
      if (event.shiftKey && document.activeElement===first) { event.preventDefault(); last.focus(); }
      if (!event.shiftKey && document.activeElement===last) { event.preventDefault(); first.focus(); }
    }
  });
  on('#studio-rail','click',event=>{ if(event.target.closest('a[href^="#"]')) setWorkspaceMenu(false); });
  on('.studio-skip','click',event=>{event.preventDefault();$('#main').focus();});
  on('#signout','click',()=>act(async()=>{
    if (uploading || dirty) throw new Error('Finish uploads and save your changes first.');
    await currentBrandFrame()?.contentWindow?.workspaceBrand?.prepareToLeave();
    await legacy('logout',{});history.replaceState(null,'','#login');await init();
  }));
  on('#inbox-button','click',()=>navigate('notifications'));
  worker(state.worker,state.engines); updateUsage(); void refreshExperience().catch(()=>{});
}
function navigate(hash){if(uploading||dirty){toast(uploading?'Wait for uploads to finish.':'Save your changes before leaving.',true);return;}location.hash=hash;}
async function route(){
  if(auth.user&&(auth.password_change_required||auth.user.password_change_required||state?.password_change_required))return renderTemporaryPassword();
  if (cleanedPreview && $('#cleaned-player').open) $('#cleaned-player').close();
  if(!auth.user){const hash=location.hash.slice(1);if(hash.startsWith('verify/')||hash.startsWith('reset/'))return renderTokenPage(hash);return renderAuth(hash==='signup'?'register':'login');}
  const hash=location.hash.slice(1)||'home';
  if((dirty||uploading)&&hash!==routeHash){history.replaceState(null,'','#'+routeHash);return toast('Save changes and finish uploads before leaving.',true);}
  if (!await allowBrandWorkspaceRoute(hash,routeHash)) return;
  if ((location.hash.slice(1)||'home') !== hash) return;
  routeHash=hash;
  view=hash.startsWith('batch/')?'batch':hash.split('/')[0];syncWorkspaceRoute(hash);
  if(view==='brand'){const destination=suiteBrandRoute(hash.slice(6));if(destination==='settings'||destination==='admin'){location.hash=destination==='admin'?'admin':'account';return;}return renderBrandWorkspace(destination);}if(view==='tools')return renderSuiteTools();
  if(view==='batch'){
    const [, batchId, action, mediaId] = hash.split('/');
    await loadBatch(Number(batchId));
    if (action === 'compare' && location.hash.slice(1) === hash) openResultEditor(Number(mediaId), 'compare');
    return;
  }clearLiveFrames();liveMedia=null;batch=null;selected=null;
  if(view==='home'){state=await api('bootstrap');updateUsage();return renderHome();}
  if(view==='notifications')return renderNotifications();if(view==='support')return renderSupport();if(view==='operations')return renderOperations();
  if(view==='workflows')return renderWorkflows();if(view==='timeline')return renderTimeline();if(view==='recovery')return renderRecovery();if(view==='privacy')return renderPrivacy();
  if(view==='setup')return renderWorkspaceSetup();
  if(view==='downloads')return renderDownloads();if(view==='presets')return renderPresets();if(view==='team')return renderTeam();if(view==='billing')return renderBilling();if(view==='account')return renderAccount();if(view==='admin')return renderAdmin();
  if(view==='invite')return renderWorkspaceInvitation(hash.split('/')[1]);
  location.hash='home';
}
function dropHTML(id='files-input') {
  return `<label class="dropzone" id="dropzone"><span class="upload-symbol">${studioIcon('upload')}</span><strong>Choose files to clean</strong><span class="drop-help">or drop photos and videos here</span><small>JPG, PNG, WebP · MP4, MOV, WebM, MKV, AVI</small><input class="file-input" type="file" id="${id}" multiple accept=".png,.jpg,.jpeg,.webp,.mp4,.mov,.webm,.mkv,.avi" aria-label="Choose images or videos"></label>`;
}
function wireDrop(callback,id='files-input'){on('#'+id,'change',e=>callback([...e.target.files]));const dz=$('#dropzone');dz.addEventListener('dragover',e=>{e.preventDefault();dz.classList.add('dragging');});dz.addEventListener('dragleave',()=>dz.classList.remove('dragging'));dz.addEventListener('drop',e=>{e.preventDefault();dz.classList.remove('dragging');callback([...e.dataTransfer.files]);});}
function batchActivity(list) {
  const recent = list.slice(0, 10).reverse();
  const peak = Math.max(1, ...recent.map(batch => Number(batch.total)));
  const bars = recent.map((batch,idx) => {
    const count = Number(batch.total);
    const title = batch.name + ' · ' + number(count) + (count === 1 ? ' file' : ' files');
    return `<a class="activity-column" href="#batch/${Number(batch.id)}" title="${esc(title)}" aria-label="${esc(title)}"><span class="bar-track"><i style="--fill:${100 * count / peak}%;--delay:${idx * 35}ms"></i></span><small>${number(count)}</small></a>`;
  }).join('');
  const metrics = [['completed','Ready to download'],['pending','In queue'],['failed','Need attention']].map(([key,title]) => {
    const count=list.reduce((total,batch)=>total + Number(batch[key]||0),0);
    return `<div class="activity-stat"><dt>${title}</dt><dd>${number(count)}</dd></div>`;
  }).join('');
  return `<section class="batch-activity" aria-label="Batch activity"><div class="activity-totals"><h2>Batch activity</h2><dl>${metrics}</dl></div>
    <div class="activity-history"><h3>Files per batch</h3>${recent.length ? '<div class="activity-chart">'+bars+'</div>' : '<p>New batches appear here as you upload.</p>'}</div></section>`;
}
let startingBatch = false;
async function startCleanupBatch(incoming) {
  if (!incoming.length || uploading || startingBatch) return;
  startingBatch = true;
  try {
    const created = await legacy('batch.create',{name:'Batch · '+new Date().toLocaleString()});
    routeHash = 'batch/'+created.id;
    history.pushState(null,'','#'+routeHash);
    view='batch';
    await loadBatch(created.id);
    await uploadFiles(incoming);
  } finally {
    startingBatch = false;
  }
}
function renderHome() {
  const list = state.batches || [];
  const projects = list.map(b => {
    const status = Number(b.pending) ? ['running','Processing'] : Number(b.failed) ? ['failed','Needs attention'] : Number(b.completed) ? ['done','Ready'] : ['','Draft'];
    const labels = JSON.parse(b.labels_json || '[]');
    return `<article class="batch-card studio-project" data-project="${Number(b.id)}">
      <div class="row spread"><span class="project-glyph">${studioIcon('folder')}</span><span class="badge ${status[0]}">${status[1]}</span></div>
      <h3><a href="#batch/${Number(b.id)}">${esc(b.name)}</a></h3>
      ${labels.length ? `<div class="project-labels">${labels.map(label=>'<span>'+esc(label)+'</span>').join('')}</div>` : ''}
      <p>${number(b.total)} files · ${number(b.completed)} ready${Number(b.failed)?' · '+number(b.failed)+' failed':''}${Number(b.expired)?' · '+number(b.expired)+' expired':''}</p>
      <div class="project-foot"><a href="#batch/${Number(b.id)}">Open batch</a><button type="button" class="quiet small" data-project-edit="${Number(b.id)}">Edit details</button></div>
    </article>`;
  }).join('');
  const welcome=studioWelcomeCopy();
  $('#main').innerHTML = `<section class="workspace-desk"><div class="desk-photo"><div class="desk-caption"><span class="desk-kicker">Photo & video workspace</span><h1>${esc(welcome.studio_home_title)} <i>${esc(welcome.studio_home_accent)}</i></h1><p>${esc(welcome.studio_home_description)}</p></div></div>
    <div class="desk-intake">${dropHTML('new-files')}<p>Multiple files · Up to 2 GB per file</p><button type="button" class="desk-sample" id="try-studio-sample">Try a sample image</button></div></section>
    <nav class="desk-shortcuts" aria-label="Creative tools">
      ${[['brand/batch','brand','Add watermarks','Place your logo across a batch'],['brand/premium/captions','captions','Create subtitles','Transcribe and edit captions'],['brand/reviews','reviews','Review projects','Collect feedback on your work']].map(([href,icon,label,detail])=>`<a href="#${href}"><span class="shortcut-icon">${studioIcon(icon)}</span><span><strong>${label}</strong><small>${detail}</small></span>${studioIcon('chevron')}</a>`).join('')}
    </nav>
    ${batchActivity(list)}\n    <section class="project-index"><div class="section-head row spread"><h2>Your batches <small>${list.length}</small></h2><div class="actions"><a class="button quiet small" href="#recovery">Resume uploads</a><a class="button quiet small" href="#timeline">Activity</a><button id="new-empty" class="small">New batch</button></div></div>
    ${projects ? '<div class="batch-grid">'+projects+'</div>' : '<div class="empty"><h3>Your first batch starts with an upload</h3><p>Choose your photos or videos above to begin.</p></div>'}</section>`;
  projectTools();
  wireDrop(incoming => act(() => startCleanupBatch(incoming)), 'new-files');
  on('#try-studio-sample','click',()=>act(startStudioSample));
  on('#new-empty','click',()=>modal('Name your batch',field('Batch name','name','','text','maxlength="150" required'),'Create batch',async d=>{const r=await legacy('batch.create',d);location.hash='batch/'+r.id;}));
}
async function loadBatch(id){if ($('#page-label')) syncWorkspaceRoute(routeHash||'batch/'+id);batchFeedback=null;const data=await api('batch',undefined,'&id='+id);batch=data.batch;files=data.files;jobs=data.jobs;selected=files.find(f=>f.kind&&!f.expired_at)?.id||null;checked=new Set(files.filter(f=>f.kind&&!f.expired_at).map(f=>f.id));dirty=false;step=files.length?3:1;comparison='original';renderBatch();worker(data.worker,data.engines||state.engines);}
let uploadIssues = [];
const uploadStageLabels={prepare:'Before upload',start:'Starting upload',transfer:'Transferring file',validation:'Validating file',processing:'Starting processing',status:'Refreshing batch status'};
function addUploadIssue(context,error,advice){
  uploadIssues.push({batch:context.batch,name:context.name,stage:context.stage,mediaId:context.mediaId||null,fileStatus:context.fileStatus||'',message:error.message||'The request could not be completed.',action:error.action||'',status:Number(error.status)||0,advice});
}
function uploadIssuesHTML() {
  const issues = uploadIssues.filter(issue => issue.batch === batch.id);
  if (!issues.length) return '';
  return '<section class="upload-issues" role="status"><strong>Some files need attention</strong>' +
    issues.map(issue => '<p><strong>' + esc(issue.name) + '</strong> · ' + esc(uploadStageLabels[issue.stage]||'Upload') + '<br>' + esc(issue.message) +
      (issue.advice?'<br>'+esc(issue.advice):'')+'</p>'+
      (issue.action||issue.mediaId?'<details><summary>Request details</summary><p class="note">'+
        [issue.action,issue.status?'HTTP '+issue.status:issue.action?'No HTTP response':'',issue.mediaId?'File ID '+issue.mediaId:'',issue.fileStatus?'Saved status: '+issue.fileStatus:''].filter(Boolean).map(esc).join(' · ')+'</p></details>':'')).join('') + '</section>';
}
function renderUploadIssuePanel(){
  const host=$('#upload-issues');if(!host)return;
  const markup=uploadIssuesHTML();
  if(host.uploadIssueMarkup!==markup){host.innerHTML=markup;host.uploadIssueMarkup=markup;}
}
function renderBatch(){
  const back = step === 2 || step === 4 ? '<button class="quiet small" id="back-to-results">Back to batch results</button>' : '';
  $('#main').innerHTML = `<a href="#home" class="button quiet back-button">All batches</a>
    ${heading(batch.name, 'Each file gets its own automatic watermark detection, cleanup and video care.', '<button class="quiet danger small" id="delete-batch">Delete batch</button>')}
    ${back}<div id="queue-banner"></div><div id="worker-warning"></div><div id="upload-issues"></div><div id="step-body"></div>`;
  renderUploadIssuePanel();
  on('#back-to-results', 'click', () => {
    if (dirty) return toast('Save your edits before leaving the editor.', true);
    step = 3;
    renderBatch();
  });
  on('#delete-batch','click',()=>modal('Delete this batch?','<p>Uploaded sources and cleaned outputs in this batch will be permanently removed from the app.</p>','Delete batch',async()=>{await legacy('batch.delete',{id:batch.id});dirty=false;location.hash='home';}));
  if(!state.worker&&files.some(f=>['queued','processing'].includes(f.status)))$('#worker-warning').innerHTML='<div class="notice">Processing is temporarily unavailable. Your uploaded files are safe and will start when the service returns.</div>';
  renderQueueBanner();void refreshExperience().catch(()=>{});if(step===1)renderUploadStep();if(step===2)renderReviewStep();if(step===3)renderResultStep();
  if(step===4){
    const file=selectedFile();
    if (!file || file.expired_at || file.status !== 'done') { step=3;renderResultStep();return; }
    $('#step-body').innerHTML=`<section class="panel"><div class="panel-head"><h2>Before and after</h2><p class="small muted">${esc(file.name)}</p></div><div id="visual"></div></section>`;
    renderVisual();
  }
}
function renderUploadStep(){
  $('#step-body').innerHTML=`<section class="panel"><div class="panel-body">${dropHTML()}<div id="upload-progress" class="upload-progress" aria-live="polite"></div><div style="margin:18px 0"><p class="automatic-note">✦ Automatic detection, cleanup and video care are included. No settings to select.</p></div><div id="file-list" class="file-list"></div></div></section><div class="step-footer"><span class="muted small">${files.length} files in this batch</span><button class="primary" id="next-review" ${!files.some(f=>f.kind)?'disabled':''}>View processing</button></div>`;
  wireDrop(incoming=>act(()=>uploadFiles(incoming)));on('#next-review','click',()=>{step=3;renderBatch();});renderFileList('#file-list',false);
}
function renderFileList(selector='#review-files',withChecks=true){
  const container=$(selector);if(!container)return;container.innerHTML=files.map(f=>`<div class="${withChecks?'file-choice':''}">${withChecks?`<input type="checkbox" data-check="${f.id}" aria-label="Select ${esc(f.name)}" ${checked.has(f.id)?'checked':''} ${f.expired_at?'disabled':''}>`:''}<button class="file-card ${f.id===selected?'selected':''}" data-select-file="${f.id}">${f.kind&&!f.expired_at?`<img src="file.php?id=${f.id}&type=thumb" alt="" loading="lazy">`:'<span class="file-placeholder">▧</span>'}<span><span class="filename" title="${esc(f.name)}">${esc(f.name)}</span><span class="file-meta">${bytes(f.source_bytes||f.expected_bytes)}${f.kind?' · '+f.width+' × '+f.height:''}</span><span class="badge ${f.status}">${f.status==='done'?'Completed':f.status==='expired'?'Expired':f.status}</span>${f.error?`<span class="error-text">${esc(f.error)}</span>`:''}</span></button></div>`).join('')||'<p class="muted small">Your files will appear here.</p>';
  $$('[data-select-file]',container).forEach(b=>b.onclick=()=>{if(dirty)return toast('Save your changes before switching files.',true);selected=Number(b.dataset.selectFile);comparison='original';if(step===1){if(uploading)return;step=3;renderBatch();}else{renderFileList();renderEditor();}});
  $$('[data-check]',container).forEach(box=>box.onchange=()=>{box.checked?checked.add(Number(box.dataset.check)):checked.delete(Number(box.dataset.check));updateSelection();});
}
function renderReviewStep(){
  $('#step-body').innerHTML=`<div class="review-top"><div class="row wrap"><button id="select-all" class="small">Select all</button><span class="selection-summary" id="selected-count"></span></div><details class="batch-tools"><summary>Batch tools</summary><div class="details-body"><button id="detect-selected" class="small">Suggest areas for selected</button><label>Processing priority<select id="priority"><option value="0">Normal</option><option value="10" ${batch.priority==10?'selected':''}>High</option><option value="-10" ${batch.priority==-10?'selected':''}>Low</option></select></label><button id="reprocess-selected">Reprocess selected</button><button id="cancel-selected" class="quiet">Cancel selected jobs</button></div></details></div><div class="studio-grid"><aside class="file-rail"><p class="rail-heading">YOUR FILES</p><div id="review-files" class="review-files"></div><p class="note">Select a file to edit. Check the files you want to process together.</p></aside><section class="panel" id="editor"></section></div><div class="step-footer process-footer"><span class="muted small">Ready when you are. Selected files use their saved settings.</span><button id="clean-selected" class="primary">Clean selected files</button></div><div class="retention-foot">${retentionNotice()}</div>`;
  renderFileList();renderEditor();updateSelection();
  on('#select-all','click',()=>{const eligible=files.filter(f=>f.kind&&!f.expired_at);checked.size===eligible.length?checked.clear():eligible.forEach(f=>checked.add(f.id));renderFileList();updateSelection();});
  on('#priority','change',e=>act(async()=>{await api('priority',{batch:batch.id,priority:Number(e.target.value)});batch.priority=Number(e.target.value);toast('Batch priority updated.');}));
  on('#detect-selected','click',()=>runTask('detect',[...checked]));
  on('#clean-selected','click',()=>cleanSelected(true));on('#reprocess-selected','click',()=>cleanSelected(true));on('#cancel-selected','click',()=>act(async()=>{await api('cancel',{batch:batch.id,ids:[...checked]});await refreshBatch();toast('Cancellation requested.');}));
}
function updateSelection(){if($('#selected-count'))$('#selected-count').textContent=checked.size+' selected';const active=jobs.some(j=>checked.has(j.media_id)&&['queued','running'].includes(j.status));if($('#clean-selected')){$('#clean-selected').disabled=!checked.size||uploading||active;$('#clean-selected').textContent=active?'Processing…':files.some(f=>checked.has(f.id)&&f.status==='done')?'Apply edits & render again':'Clean selected files';$('#reprocess-selected').disabled=!checked.size||active;$('#detect-selected').disabled=!checked.size||active;}}
async function cleanSelected(reprocess){await act(async()=>{if(!checked.size)throw new Error('Select at least one file.');if(dirty)await saveEdits();const r=await api('queue',{batch:batch.id,ids:[...checked],reprocess});toast(r.queued+' files queued. You can close the tab after uploads finish.');await refreshBatch();step=3;renderBatch();});}
function selectedFile(){return files.find(f=>f.id===selected);}
function videoCareHTML(f){
  const h=f.health;
  return `<details class="video-care"><summary>Video care <span class="summary-note">Optional repairs</span></summary><div class="details-body stack"><div class="health-report"><div class="row spread"><strong>${h?'Quick check results':'Check playback before you render'}</strong><button id="check-video" class="small">${h?'Check again':'Check video'}</button></div>${h?`<ul>${h.findings.map(item=>`<li>${esc(item)}</li>`).join('')}</ul><p class="note">Scanned ${number(h.scan_seconds)} seconds${h.full_scan?' (full clip)':' from the start'}. This is a timing / decode check, not a visual or lip-sync assessment.</p>`:'<p class="note">Scans the first 30 seconds for decode warnings, uneven timing and possible freezes. Still shots may be intentional.</p>'}</div><div class="repair-options"><label class="repair-option"><input type="checkbox" name="repair_playback" ${options.repair_playback?'checked':''}><span><strong>Smoother playback</strong><small>Normalize frame timing; skip damaged packets where possible.</small></span></label><label class="repair-option"><input type="checkbox" name="repair_audio" ${options.repair_audio?'checked':''}><span><strong>Repair audio timing</strong><small>Resample sound to reduce timestamp drift.</small></span></label><label class="repair-option"><input type="checkbox" name="stabilize_cleanup" ${options.stabilize_cleanup?'checked':''}><span><strong>Steadier watermark cleanup</strong><small>Reduce shimmer in mostly static areas. Slower rendering.</small></span></label><label class="repair-option"><input type="checkbox" name="reduce_flicker" ${options.reduce_flicker?'checked':''}><span><strong>Reduce brightness flicker</strong><small>Smooth brightness changes across the whole clip.</small></span></label></div><details><summary>Sound early or late?</summary><div class="details-body">${field('Audio adjustment (milliseconds)','audio_offset_ms',options.audio_offset_ms,'number','min="-5000" max="5000" step="50"')}<p class="note">Positive delays sound; negative brings it earlier. Try 100 ms steps, then listen to the preview. Audio repair exports AAC.</p></div></details><p class="note">Missing footage and existing blur cannot be reconstructed. Flicker reduction can change intentional lighting effects; check moving scenes for trails.</p></div></details>`;
}
function renderEditor(){
  const f=selectedFile();if(!f||!f.kind||f.expired_at){$('#editor').innerHTML=`<div class="empty" style="border:0"><div class="empty-icon">▧</div><h3>${f?.expired_at?'This video has expired':'Choose a file to review'}</h3><p>${f?.expired_at?'The older video was removed automatically. Upload it again if you need another copy.':'Choose a file from the list. You can resume an incomplete upload by selecting the same file again.'}</p>${f?'<button id="remove-file" class="danger">Remove file record</button>':''}</div>`;wireRemove();return;}
  areas=structuredClone(f.areas||batch.areas);options={...defaultOptions,...batch.options,...f.options};activeArea=0;dirty=false;
  const pending=jobs.filter(j=>j.media_id===f.id&&['queued','running'].includes(j.status));
  $('#editor').innerHTML=`<div class="panel-head"><div class="row spread"><h2>Make the finishing touches</h2><span class="badge ${f.status}">${f.status==='done'?'Completed':f.status}</span></div><p class="muted small editor-meta">${esc(f.name)}</p></div><div class="review-toolbar"><button id="detect-one">Suggest watermark area</button><select id="load-preset" aria-label="Load saved preset"><option value="">Use a saved preset</option>${(state.presets||[]).map(p=>`<option value="${p.id}">${esc(p.name)}</option>`).join('')}</select><button id="make-preview" class="primary">Preview these changes</button></div>${pending.length?`<div class="editor-hint"><span class="busy-spinner"></span> ${pending.map(j=>esc(j.type)+' '+esc(j.status)+' '+j.progress+'%').join(' · ')}</div>`:''}${f.detection?`<div class="editor-hint">${esc(f.detection.message)} ${f.detection.areas?.length?'<button id="use-detection" class="small">Use suggestion</button>':''}</div>`:''}<div class="panel-body" style="padding-bottom:0"><div class="segmented"><button data-preview="original" class="${comparison==='original'?'active':''}">Mark area</button><button data-preview="preview" ${!f.preview_at?'disabled':''} class="${comparison==='preview'?'active':''}">Short preview</button><button data-preview="compare" ${f.status!=='done'?'disabled':''} class="${comparison==='compare'?'active':''}">Before / after</button></div><p class="note canvas-instruction">Draw a tight rectangle around the watermark. The preview lets you check the result.</p></div><div id="visual"></div><div class="editor-controls" id="editing-controls"><div class="area-toolbar"><div class="areas-bar" id="area-tabs"></div><button id="add-area" class="small">＋ Add area</button></div>${f.kind==='video'?videoCareHTML(f):''}<details><summary>Precise area & timing</summary><div class="details-body stack"><div class="coordinates">${[['x','Left %'],['y','Top %'],['w','Width %'],['h','Height %']].map(([k,l])=>`<label>${l}<input data-coordinate="${k}" type="number" min="0" max="100" step="0.1"></label>`).join('')}</div>${f.kind==='video'?`<div class="field-grid">${field('Area starts at (seconds)','area_start',0,'number','min="0" step="0.1"')}${field('Area ends at (0 = full clip)','area_end',0,'number','min="0" step="0.1"')}</div>`:''}<button id="remove-area" class="quiet danger small">Remove this area</button>${f.kind==='video'?`<div class="row wrap"><button id="track-one">Analyze watermark motion</button><span class="note">${f.tracked?'Motion analysis ready':'Only needed for moving watermarks'}</span></div>${checkbox('Follow the analyzed watermark motion','tracking',options.tracking)}`:''}</div></details><details><summary>Cleanup quality & export</summary><div class="details-body stack"><div class="field-grid">${selectField('Cleanup method','mode',[['standard','Standard · faster'],['enhanced','Enhanced · nearby detail']],options.mode)}${selectField('Quality','quality',[['compact','Compact'],['high','High'],['maximum','Maximum']],options.quality)}${selectField('Output height','resolution',[['source','Original dimensions'],['720','Up to 720 px'],['1080','Up to 1080 px'],['2160','Up to 2160 px']],options.resolution)}${selectField('Audio output','audio',[['preserve','Preserve when compatible'],['aac','AAC 192 kbps'],['mute','Remove audio']],options.audio)}${field('Filename suffix','suffix',options.suffix)}${field('Filename pattern','filename_pattern',options.filename_pattern)}</div><p class="note">Filename tokens: {original}, {suffix}, {index}, {date}. A tight area and enhanced cleanup can help textured backgrounds. Existing blur or missing detail cannot be recovered.</p><button id="save-preset">Save these settings as a preset</button></div></details><details><summary>Preview range</summary><div class="details-body field-grid">${field('Preview starts at (seconds)','preview_start',0,'number','min="0" step="0.1"')}${selectField('Preview length','preview_duration',[[3,'3 seconds'],[5,'5 seconds'],[10,'10 seconds']],3)}</div></details><label>Apply edits to<select id="edit-scope"><option value="file">This file only</option><option value="batch">Every file in this batch</option></select></label><div class="editor-primary-actions"><button id="save-edits">Save settings</button><button class="quiet danger small" id="remove-file">Remove file</button></div><p class="note">Previewing saves your settings. When you're happy, use Clean selected files below.</p></div>`;
  renderAreaTabs();renderVisual();wireRemove();
  $$('[data-preview]').forEach(b=>b.onclick=()=>{comparison=b.dataset.preview;$$('[data-preview]').forEach(x=>x.classList.toggle('active',x===b));renderVisual();});
  $$('[data-coordinate]').forEach(el=>el.oninput=()=>{areas[activeArea][el.dataset.coordinate]=Number(el.value)/100;markDirty(false);paintAreas();});
  ['area_start','area_end'].forEach(name=>on(`[name=${name}]`,'input',e=>{areas[activeArea][name==='area_start'?'start':'end']=Number(e.target.value);markDirty(false);}));
  ['quality','resolution','audio','mode','suffix','filename_pattern','tracking','repair_playback','repair_audio','audio_offset_ms','reduce_flicker','stabilize_cleanup'].forEach(name=>on(`[name=${name}]`,'change',e=>{options[name]=e.target.type==='checkbox'?e.target.checked:e.target.value;markDirty(false);}));
  on('#add-area','click',()=>{if(areas.length>=8)return toast('You can add up to eight areas.',true);areas.push({x:.6,y:.6,w:.12,h:.08,start:0,end:0});activeArea=areas.length-1;markDirty();renderAreaTabs();});
  on('#remove-area','click',()=>{if(areas.length===1)return toast('Keep at least one watermark area.',true);areas.splice(activeArea,1);activeArea=Math.min(activeArea,areas.length-1);markDirty();renderAreaTabs();});
  on('#check-video','click',()=>runTask('health',[f.id]));
  on('#detect-one','click',()=>runTask('detect',[f.id]));on('#track-one','click',()=>runTask('track',[f.id]));
  on('#use-detection','click',()=>{areas=structuredClone(f.detection.areas);activeArea=0;markDirty();renderAreaTabs();comparison='original';renderVisual();});
  on('#save-edits','click',()=>act(async()=>{await saveEdits();toast('Settings saved.');}));
  on('#make-preview','click',()=>runTask('preview',[f.id]));
  on('#load-preset','change',e=>{const p=state.presets.find(p=>String(p.id)===e.target.value);if(!p)return;areas=JSON.parse(p.areas_json);options={...defaultOptions,...JSON.parse(p.options_json)};activeArea=0;for(const [k,v]of Object.entries(options)){const input=$(`[name=${k}]`);if(input){if(input.type==='checkbox')input.checked=v;else input.value=v;}}markDirty();renderAreaTabs();});
  on('#save-preset','click',()=>modal('Save this preset',field('Preset name','name','','text','required maxlength="100"'),'Save preset',async d=>{await api('preset.save',{...d,areas,options});state.presets=(await api('presets')).presets;toast('Preset saved.');}));
  const busy=!!pending.length;if(busy)$$('#editing-controls input,#editing-controls select,#editing-controls button,#detect-one,#load-preset').forEach(el=>el.disabled=true);
}
function wireRemove(){on('#remove-file','click',()=>modal('Remove this file?','<p>This removes the uploaded source and all generated copies from the app.</p>','Remove file',async()=>{await legacy('media.delete',{id:selected});dirty=false;selected=null;await refreshBatch();}));}
function markDirty(update=true){dirty=true;if($('#save-edits'))$('#save-edits').textContent='Save settings *';if(update){updateAreaInputs();paintAreas();}}
function updateAreaInputs(){const a=areas[activeArea];if(!a)return;$$('[data-coordinate]').forEach(el=>el.value=(a[el.dataset.coordinate]*100).toFixed(2));if($('[name=area_start]'))$('[name=area_start]').value=a.start||0;if($('[name=area_end]'))$('[name=area_end]').value=a.end||0;}
function renderAreaTabs(){const bar=$('#area-tabs');if(!bar)return;bar.innerHTML=areas.map((a,i)=>`<button class="area-chip ${i===activeArea?'active':''}" data-area="${i}">Area ${i+1}</button>`).join('');$$('[data-area]').forEach(b=>b.onclick=()=>{activeArea=Number(b.dataset.area);renderAreaTabs();paintAreas();});updateAreaInputs();paintAreas();}
function paintAreas(){const layer=$('#mask-layer');if(!layer)return;layer.innerHTML=areas.map((a,i)=>`<div class="mask-box ${i===activeArea?'':'inactive'}" style="left:${a.x*100}%;top:${a.y*100}%;width:${a.w*100}%;height:${a.h*100}%"><span>${i+1}</span></div>`).join('');}
function renderVisual(){
  const f=selectedFile();if(!f)return;const el=$('#visual');
  if(comparison==='original'){
    el.innerHTML=`<div class="preview-area"><div class="canvas-frame" id="canvas-frame"><img src="file.php?id=${f.id}&type=thumb" alt="Original media with editable watermark areas"><div id="mask-layer"></div></div></div>`;paintAreas();const frame=$('#canvas-frame');let origin=null;
    const point=e=>{const r=frame.getBoundingClientRect();return{x:Math.max(0,Math.min(1,(e.clientX-r.left)/r.width)),y:Math.max(0,Math.min(1,(e.clientY-r.top)/r.height))};};
    frame.onpointerdown=e=>{if(e.button!==0||jobs.some(j=>j.media_id===f.id&&['queued','running'].includes(j.status)))return;origin=point(e);frame.setPointerCapture(e.pointerId);};frame.onpointermove=e=>{if(!origin)return;const p=point(e);areas[activeArea]={...areas[activeArea],x:Math.min(origin.x,p.x),y:Math.min(origin.y,p.y),w:Math.abs(origin.x-p.x),h:Math.abs(origin.y-p.y)};markDirty();};frame.onpointerup=()=>origin=null;frame.onpointercancel=()=>origin=null;return;
  }
  const type=comparison==='preview'?'preview':'output';const lastPreview=jobs.find(j=>j.media_id===f.id&&j.type==='preview'&&j.status==='done');const offset=comparison==='preview'?Number(JSON.parse(lastPreview?.result_json||'{}').start||0):0;
  const media=(id,t,label)=>`<div class="compare-pane"><span>${label}</span>${f.kind==='video'?`<video id="${id}" src="file.php?id=${f.id}&type=${t}" preload="metadata" playsinline ${id==='before-video'?'controls':'muted'}></video>`:`<img src="file.php?id=${f.id}&type=${t}" alt="${label}">`}</div>`;
  el.innerHTML=`<div class="panel-body" style="padding-top:0"><div class="compare-grid" id="comparison-grid">${media('before-video','source','Original')}${media('after-video',type,comparison==='preview'?'Short preview':'Cleaned')}</div><div class="comparison-controls"><label class="row small">Zoom <input type="range" min="1" max="3" step="0.25" value="1" id="zoom"></label>${f.kind==='video'?'<label class="row small">Listen to <select id="compare-audio"><option value="cleaned">Cleaned audio</option><option value="original">Original audio</option><option value="mute">Mute both</option></select></label>':''}<span class="note">${f.kind==='video'?'Play using the left controls. Picture and sound stay synchronized.':'Zoom in to inspect the repaired area.'}</span></div></div>`;
  on('#zoom','input',e=>$$('#comparison-grid video,#comparison-grid img').forEach(m=>m.style.transform=`scale(${e.target.value})`));
  if(f.kind==='video'){const a=$('#before-video'),b=$('#after-video');a.muted=true;b.muted=false;on('#compare-audio','change',e=>{a.muted=e.target.value!=='original';b.muted=e.target.value!=='cleaned';});a.addEventListener('loadedmetadata',()=>{if(offset)a.currentTime=offset;});a.addEventListener('play',()=>{if(a.currentTime<offset)a.currentTime=offset;b.currentTime=Math.max(0,a.currentTime-offset);b.play().catch(()=>{});});a.addEventListener('pause',()=>b.pause());a.addEventListener('seeking',()=>{b.currentTime=Math.max(0,a.currentTime-offset);});a.addEventListener('ratechange',()=>b.playbackRate=a.playbackRate);a.addEventListener('timeupdate',()=>{if(comparison==='preview'&&b.duration&&a.currentTime>=offset+b.duration){a.pause();return;}if(Math.abs(a.currentTime-offset-b.currentTime)>.18)b.currentTime=Math.max(0,a.currentTime-offset);});b.addEventListener('ended',()=>a.pause());}
}
async function saveEdits(){const scope=$('#edit-scope')?.value||'file';await api('workspace.save',{batch:batch.id,id:scope==='batch'?0:selected,areas,options});if(scope==='batch'){batch.areas=structuredClone(areas);batch.options={...options};files.forEach(f=>{f.areas=null;f.options=null;});}else{const f=selectedFile();f.areas=structuredClone(areas);f.options={...options};}dirty=false;if($('#save-edits'))$('#save-edits').textContent='Save settings';}
function runTask(type,ids){act(async()=>{if(dirty)await saveEdits();const start=Number($('[name=preview_start]')?.value||0),duration=Number($('[name=preview_duration]')?.value||3);await api('task',{type,ids,start,duration});toast(type==='detect'?'Finding watermark suggestions…':type==='track'?'Analyzing watermark motion…':type==='health'?'Checking the first 30 seconds…':'Generating a short preview…');await refreshBatch();});}
let liveFrames=[],liveMedia=null,liveVersion=0,liveLoading=false;
function clearLiveFrames(){liveFrames.forEach(f=>URL.revokeObjectURL?.(f.url));liveFrames=[];liveVersion=0;}
function paintLiveFrames(){const latest=liveFrames[liveFrames.length-1],img=$('#live-frame');if(latest&&img&&img.getAttribute('src')!==latest.url){img.src=latest.url;img.alt='Actual processed frame '+latest.frame;$('#live-caption').textContent='Processed frame · live sample';}const strip=$('#frame-strip');if(!strip||!latest||strip.dataset.version===latest.url)return;strip.dataset.version=latest.url;strip.innerHTML=liveFrames.map(frame=>`<figure><img src="${frame.url}" alt="Processed frame ${frame.frame}"><figcaption>F ${number(frame.frame)}</figcaption></figure>`).join('');}
function activeFile(){return files.find(f=>f.status==='processing')||files.find(f=>f.status==='queued');}
const stageNames={detecting:'Finding the watermark',checking:'Checking video health',preparing:'Repairing timing',cleaning:'Cleaning each frame',quality:'Checking visual quality',refining:'Refining the detected area',verifying:'Verifying the final video',complete:'Ready to download'};
function resultSignature(){
  return JSON.stringify(files.map(f=>[f.id,f.status,f.error,f.quality,f.auto_finish_eligible,f.auto_wait_until]));
}
let resultState='';
let submittingBatch=null;
let batchFeedback=null;
function isBatchCandidate(file) {
  if (!file.kind || file.expired_at || file.auto_wait_until) return false;
  if (typeof file.auto_finish_eligible === 'boolean') return file.auto_finish_eligible;
  if (['ready','failed','canceled'].includes(file.status)) return true;
  return file.status === 'done' && (!file.automation?.automatic || file.quality?.status === 'review' || file.automation.watermark === 'not_detected');
}
function countLabel(count, singular, plural = singular + 's') {
  return number(count) + ' ' + (count === 1 ? singular : plural);
}
function batchFeedbackHTML() {
  if (batchFeedback?.id !== batch.id) return '';
  const blocked = (batchFeedback.blocked || []).filter(detail =>
    files.some(file => Number(file.id) === Number(detail.id) && !file.auto_wait_until && !['done','queued','processing','expired'].includes(file.status)));
  if (!blocked.length) return '';
  return `<div class="notice" role="status"><strong>${countLabel(blocked.length,'file')} could not start.</strong>
    <ul>${blocked.map(detail => `<li>${esc(files.find(file=>Number(file.id)===Number(detail.id))?.name)} · ${esc(detail.reason)}</li>`).join('')}</ul></div>`;
}
async function finishWholeBatch() {
  const id=batch.id;
  if (submittingBatch===id) return;
  submittingBatch=id;
  const button=$('#finish-batch');
  if (button) {button.disabled=true;button.textContent='Starting…';}
  try {
    const result=await api('batch.autofinish',{batch:id});
    if (view!=='batch' || batch?.id!==id) return;
    batchFeedback={id,blocked:result.blocked};
    const summary=[];
    if (result.queued) summary.push(countLabel(result.queued,'file')+' queued');
    if (result.waiting) summary.push(countLabel(result.waiting,'file')+' waiting for allowance');
    if (result.blocked?.length) summary.push(countLabel(result.blocked.length,'file')+' could not start');
    if (!summary.length) summary.push(result.already_active?'Processing is already underway':'No files need another automatic pass');
    toast(summary.join(' · ')+'.', Boolean(result.blocked?.length));
    await refreshBatch();
  } finally {
    if (submittingBatch===id) submittingBatch=null;
    if (view==='batch' && batch?.id===id && step===3) renderResultStep();
  }
}
function renderResultStep(){
  const done=files.filter(f=>f.status==='done'&&!f.expired_at),active=activeFile();
  const deferred=files.filter(f=>f.auto_wait_until&&!f.expired_at);
  const unfinished=files.filter(f=>['ready','failed','canceled'].includes(f.status)&&f.kind&&!f.expired_at&&!f.auto_wait_until);
  const eligible=files.filter(isBatchCandidate);
  const running=files.filter(f=>['queued','processing'].includes(f.status)).length;
  const reset=deferred.map(file=>file.auto_wait_until).sort()[0];
  const expired=files.filter(file=>file.expired_at||file.status==='expired').length;
  const status=[countLabel(files.length,'file')+' in batch',number(done.length)+' ready',running ? number(running)+' in progress' : '', deferred.length ? number(deferred.length)+' waiting for allowance' : '', expired ? number(expired)+' expired' : ''].filter(Boolean).join(' · ');
  resultState=resultSignature();
  const live = active ? `<section class="live-workspace"><div class="live-heading"><div><span class="eyebrow">AUTOMATIC FINISHING</span><h2 id="live-stage">${esc(stageNames[active.processing?.stage]||'Your batch is in the queue')}</h2><p>${esc(active.name)}</p></div><span class="live-indicator">${active.status==='processing'?'LIVE':'QUEUED'}</span></div><div class="live-canvas"><img id="live-frame" src="file.php?id=${active.id}&type=thumb" alt="Uploaded source while waiting for a processed frame"><div class="frame-overlay"><span id="live-caption">Waiting for processed frames</span><strong id="live-count">${active.status==='queued'?'Starting soon':'Analyzing your file'}</strong></div></div><div class="frame-strip" id="frame-strip"></div><div class="live-stages"><span data-stage="detecting">01 Detect</span><span data-stage="preparing">02 Repair</span><span data-stage="cleaning">03 Clean</span><span data-stage="verifying">04 Verify</span></div><div class="live-footer"><span>Real processed frames, sampled during rendering. Your original is preserved.</span><button id="cancel-auto" class="quiet small">Cancel processing</button></div></section>` : '';
  const headingText = eligible.length ? 'Finish this batch' : running ? 'Processing your batch' : deferred.length ? 'Waiting for video allowance' : done.length ? 'Your batch is ready' : 'Batch results';
  $('#step-body').innerHTML=`<section class="panel batch-finish-panel"><div>
    <h2>${headingText}</h2><p>${esc(status)}</p>
    ${eligible.length ? '<p class="note">Process all files together. Finished results that pass the automatic checks are kept.</p>' : ''}
    ${deferred.length?`<p class="note" role="status">${countLabel(deferred.length,'video')} will start automatically when allowance is available. Next check: ${esc(niceDate(reset))} (your local time).</p>
    <details class="batch-deferred"><summary>Show waiting files</summary><ul>${deferred.map(file=>`<li>${esc(file.name)}</li>`).join('')}</ul>
    <button type="button" class="quiet small" id="cancel-waiting">Cancel waiting files</button></details>`:''}
    ${deferred.length && done.length && state.retained_videos>0 && done.length+deferred.length>state.retained_videos?`<p class="note">Your plan keeps ${number(state.retained_videos)} finished videos. Download ready files before later ones replace them.</p>`:''}
    </div><div class="actions">${eligible.length?`<button id="finish-batch" type="button" class="primary" ${submittingBatch===batch.id?'disabled':''}>${submittingBatch===batch.id?'Starting…':'Process all files'}</button>`:''}
    ${done.length?`<a class="button ${eligible.length?'':'primary'}" href="download.php?batch=${batch.id}">Download all ready (${number(done.length)}) · ZIP</a>`:''}
    <label class="button batch-add-files">Add files<input type="file" id="add-more" class="file-input" multiple accept=".png,.jpg,.jpeg,.webp,.mp4,.mov,.webm,.mkv,.avi" aria-label="Add files to this batch"></label></div></section>
    ${batchFeedbackHTML()}${live}
    ${unfinished.length?`<section class="panel batch-pending"><details><summary>${countLabel(unfinished.length,'file')} awaiting processing</summary>
      <ul>${unfinished.map(f=>`<li><strong>${esc(f.name)}</strong> · ${esc(f.error||f.status)}</li>`).join('')}</ul></details></section>`:''}
    ${done.length?`<section aria-label="Completed files"><h2>Preview &amp; download</h2><div class="downloads-grid">${done.map(downloadCard).join('')}</div></section>`:''}
    <div id="result-jobs"></div><div class="retention-foot">${retentionNotice()}</div>`;
  on('#finish-batch','click',()=>act(finishWholeBatch));
  on('#cancel-waiting','click',event=>act(async()=>{
    const ids=files.filter(file=>file.auto_wait_until&&!file.expired_at).map(file=>file.id);
    if (!ids.length) return;
    const button=event.currentTarget;
    button.disabled=true;
    try {
      await api('cancel',{batch:batch.id,ids});
      await refreshBatch();
      toast('Canceled automatic processing for the waiting files.');
    } finally {button.disabled=false;}
  }));
  on('#add-more','change',event=>act(()=>uploadFiles([...event.target.files])));
  wireDownloadCards(done);
  on('#cancel-auto','click',()=>act(async()=>{await api('cancel',{batch:batch.id,ids:files.filter(f=>['queued','processing'].includes(f.status)).map(f=>f.id)});await refreshBatch();}));
  updateLiveView();renderJobSummary();
}
async function updateLiveView(){
  const f=activeFile();if(!f){clearLiveFrames();liveMedia=null;return;}
  if(liveMedia!==f.id){clearLiveFrames();liveMedia=f.id;}
  const p=f.processing||{},stage=p.stage||'queued';if($('#live-stage'))$('#live-stage').textContent=stageNames[stage]||'Your batch is in the queue';
  if($('#live-count'))$('#live-count').textContent=p.frame?'Frame '+number(p.frame)+(p.total?' / ~'+number(p.total):''):stage==='queued'?'Starting soon':stage==='verifying'?'Checking the complete result':'Analyzing your file';
  $$('[data-stage]').forEach(el=>el.classList.toggle('active',el.dataset.stage===stage||(stage==='checking'&&el.dataset.stage==='detecting')));
  paintLiveFrames();if(!p.live||!p.frame||p.frame===liveVersion||liveLoading)return;
  liveLoading=true;const id=f.id;
  try{const response=await fetch('file.php?id='+id+'&type=live&frame='+p.frame);if(!response.ok)return;const blob=await response.blob();if(liveMedia!==id||step!==3)return;const url=URL.createObjectURL(blob);liveFrames.push({url,frame:p.frame});if(liveFrames.length>5)URL.revokeObjectURL(liveFrames.shift().url);liveVersion=p.frame;
    paintLiveFrames();
  }catch{}finally{liveLoading=false;}
}
function resultPreviewButton(file) {
  const label = file.kind === 'video' ? 'Play video' : 'View image';
  return `<button type="button" class="result-preview-trigger" data-preview-result="${Number(file.id)}" aria-haspopup="dialog" aria-label="${label}: ${esc(file.name)}">
    <img src="file.php?id=${Number(file.id)}&amp;type=${file.clean_thumb_at ? 'clean_thumb' : 'thumb'}" alt="" loading="lazy">
    <span class="result-preview-label"><span aria-hidden="true">${file.kind === 'video' ? '▶' : '⤢'}</span>${label}</span>
  </button>`;
}

let cleanedPreview = null;
function releaseResultMedia() {
  const stage = $('#cleaned-player-stage');
  const media = stage.firstElementChild;
  if (!media) return;
  media.onerror = null;
  if (media.tagName === 'VIDEO') {
    media.pause();
    media.removeAttribute('src');
    media.load();
  }
  stage.replaceChildren();
}

function updatePreviewNavigation() {
  const {rows, current} = cleanedPreview;
  const index = rows.findIndex(row => row.id === current.id);
  $('#cleaned-player-position').textContent = `Cleaned result ${index + 1} of ${rows.length}`;
  $('#cleaned-player-prev').disabled = index <= 0;
  $('#cleaned-player-next').disabled = index >= rows.length - 1;
}

function showResultMedia(file) {
  releaseResultMedia();
  cleanedPreview.current = file;
  updatePreviewNavigation();
  $('#cleaned-player-title').textContent = file.name;
  const url = `file.php?id=${Number(file.id)}&type=output`;
  $('#cleaned-player-download').href = url + '&download=1';
  $('#cleaned-player-zip').href = `download.php?batch=${Number(file.batch_id)}`;
  const message = $('#cleaned-player-message');
  message.hidden = true;
  message.textContent = '';
  const video = file.kind === 'video';
  const media = document.createElement(video ? 'video' : 'img');
  if (video) {
    media.controls = true;
    media.playsInline = true;
    media.preload = 'metadata';
    media.setAttribute('aria-label', 'Cleaned video: ' + file.name);
  } else {
    media.alt = 'Cleaned image: ' + file.name;
  }
  media.onerror = () => {
    message.textContent = 'The preview could not load. Try downloading the file or reopen your results.';
    message.hidden = false;
  };
  $('#cleaned-player-stage').append(media);
  media.src = url;
  if (video) media.play().catch(() => {}); // Native controls remain available if autoplay is blocked.
}

function openResultPreview(rows, file, trigger) {
  const dialog = $('#cleaned-player');
  cleanedPreview = {rows, current: file, trigger};
  const move = offset => {
    const {rows, current} = cleanedPreview;
    const next = rows[rows.findIndex(row => row.id === current.id) + offset];
    if (next) showResultMedia(next);
  };
  $('#cleaned-player-prev').onclick = () => move(-1);
  $('#cleaned-player-next').onclick = () => move(1);
  $('#cleaned-player-close').onclick = () => dialog.close();
  dialog.onclose = () => {
    if (dialog.open) return;
    releaseResultMedia();
    const {trigger, current} = cleanedPreview;
    cleanedPreview = null;
    const focusTarget = trigger.isConnected ? trigger : $(`[data-preview-result="${Number(current.id)}"]`);
    focusTarget?.focus({preventScroll:true});
  };
  dialog.showModal();
  showResultMedia(file);
}

function bindResultPreviews(rows) {
  if (cleanedPreview && rows.some(row => row.id === cleanedPreview.current.id)) {
    cleanedPreview.rows = rows;
    updatePreviewNavigation();
  }
  const byId = new Map(rows.map(file => [String(file.id), file]));
  $$('[data-preview-result]').forEach(button => {
    const file = byId.get(button.dataset.previewResult);
    if (file) button.onclick = () => openResultPreview(rows, file, button);
  });
}

function downloadCard(f){
  const watermarked = f.automation?.watermark === 'detected';
  const summary = f.quality?.status==='review' ? 'Possible visual issue after cleanup' : watermarked ? 'Watermark cleanup applied' : f.automation?.watermark === 'not_detected' ? 'No supported watermark detected' : 'Processed';
  return `<article class="download-card">${resultPreviewButton(f)}<div class="body">
    <h3 title="${esc(f.name)}">${esc(f.name)}</h3><p class="note">${f.width} × ${f.height} · ${bytes(f.output_bytes)}</p>
    <span class="result-label">${summary}</span>
    <div class="actions"><a class="button primary" href="file.php?id=${f.id}&type=output&download=1">Download</a><button data-compare-file="${f.id}">Compare</button></div>
    <details class="result-report"><summary>Details &amp; tools</summary><div class="details-body">
    ${[...(f.automation?.actions||[]),...(f.automation?.notes||[])].map(text=>`<p>${esc(text)}</p>`).join('')}${qualityHTML(f)}
    <div class="actions"><button data-correct-file="${f.id}">Advanced editor</button><button class="suite-brand-result" data-brand-result="${f.id}">Add your watermark</button><button class="quiet small" data-report="${f.id}">Report issue</button></div></div></details></div></article>`;
}
function openResultEditor(id, mode) {
  if (!files.some(file => file.id === id && file.status === 'done')) return;
  selected = id;
  checked = new Set([id]);
  step = mode === 'compare' ? 4 : 2;
  comparison = mode;
  renderBatch();
}
function wireDownloadCards(readyFiles) {
  bindResultPreviews(readyFiles);
  bindSupportButtons();
  $$('[data-compare-file]').forEach(button => button.onclick = () => openResultEditor(Number(button.dataset.compareFile), 'compare'));
  $$('[data-correct-file]').forEach(button => button.onclick = () => openResultEditor(Number(button.dataset.correctFile), 'original'));
}
function renderJobSummary(){const el=$('#result-jobs');if(!el)return;const active=jobs.filter(j=>['queued','running'].includes(j.status) || (
    j.status==='failed' && files.some(f => f.id===j.media_id && f.status==='failed') &&
    !jobs.some(later => later.media_id===j.media_id && later.type===j.type && later.id>j.id)
  ));el.innerHTML=active.length?`<div class="panel"><div class="panel-body job-list">${active.map(j=>`<div class="job-row"><div><strong class="small">${esc(files.find(f=>f.id===j.media_id)?.name||j.type)}</strong><p class="note">${esc(j.type)} · ${esc(j.retry_reason||j.error||j.status)}${j.available_at?' · Retry at '+niceDate(j.available_at):''}</p></div><span class="badge ${j.status}">${esc(j.status)}</span></div>`).join('')}</div></div>`:'';}
async function refreshBatch(snapshot=null){
  if(!batch||view!=='batch')return;const id=batch.id;const old=selectedFile();const signature=old?JSON.stringify([old.status,old.preview_at,old.detection,old.health,old.tracked,jobs.filter(j=>j.media_id===selected).map(j=>[j.id,j.status])]):'';
  if(snapshot&&Number(snapshot.batch?.id)!==Number(id))return;
  const data=snapshot||await api('batch',undefined,'&id='+id);if(!batch||batch.id!==id||view!=='batch')return;files=data.files;jobs=data.jobs;batch=data.batch;state.worker=data.worker;if(data.engines)state.engines=data.engines;if(data.account){state.account=data.account;updateUsage();}worker(data.worker,data.engines||state.engines);if($('#worker-warning'))$('#worker-warning').hidden=data.worker||!files.some(f=>['queued','processing'].includes(f.status));
  uploadIssues=uploadIssues.filter(issue=>issue.batch!==id || (issue.stage!=='status' && !(issue.mediaId && ['validation','processing'].includes(issue.stage) && files.some(file=>Number(file.id)===Number(issue.mediaId)&&['queued','processing','done'].includes(file.status)))));
  renderUploadIssuePanel();
  if(!files.some(f=>f.id===selected))selected=files.find(f=>f.kind&&!f.expired_at)?.id||files[0]?.id||null;const f=selectedFile();const next=f?JSON.stringify([f.status,f.preview_at,f.detection,f.health,f.tracked,jobs.filter(j=>j.media_id===selected).map(j=>[j.id,j.status])]):'';
  checked=new Set([...checked].filter(id=>files.some(f=>f.id===id&&!f.expired_at)));
  if(step===1){renderFileList('#file-list',false);if($('#next-review'))$('#next-review').disabled=uploading||!files.some(f=>f.kind);}
  if(step===2){renderFileList();if(signature!==next&&!dirty)renderEditor();updateSelection();}
  if(step===3){if(resultState!==resultSignature())renderResultStep();else{updateLiveView();renderJobSummary();}}
}
async function uploadFiles(incoming){
  if(uploading)throw new Error('An upload is already in progress.');
  if(!incoming.length)return;
  const batchId=batch.id;
  const added=incoming.filter(f=>!files.some(m=>m.status==='uploading'&&m.name===f.name&&m.expected_bytes===f.size)).length;
  if(added+files.length>100)throw new Error('Use at most 100 files in one batch.');
  uploadIssues=uploadIssues.filter(issue=>issue.batch!==batchId||!incoming.some(file=>file.name===issue.name));
  uploading=true;step=1;renderBatch();$('#files-input').disabled=true;$('#next-review').disabled=true;
  let failed=0,opened=false,statusAuthError=null;
  const successful=[];
  const refresh=async snapshot=>{
    try{await refreshBatch(snapshot);}
    catch(error){
      uploadIssues=uploadIssues.filter(issue=>issue.batch!==batchId||issue.stage!=='status');
      addUploadIssue({batch:batchId,name:'Batch status',stage:'status'},error,successful.length
        ? 'Your completed uploads are saved. Refresh or reopen this batch to see their current processing status; do not upload another copy.'
        : 'Refresh or reopen this batch to check the saved file status before selecting a file again.');
      if([401,428].includes(error.status))statusAuthError=error;
    }
  };
  try{
    await api('batch.uploading',{id:batchId,active:true});opened=true;
    for(let i=0;i<incoming.length;i++){
      const file=incoming[i];
      const context={batch:batchId,name:file.name,stage:'prepare',mediaId:null,fileStatus:''};
      let offset=0,uploaded=false,snapshot=null;
      const report=(position,label='Uploading')=>{
        const el=$('#upload-progress');if(!el||batch?.id!==batchId||view!=='batch')return;
        const percent=file.size?Math.min(100,Math.round(position/file.size*100)):0;
        el.innerHTML=`<strong>${label} ${i+1} of ${incoming.length}</strong><br>${esc(file.name)} · ${percent}%<div class="progress-track" style="margin-top:8px"><div class="progress-fill" style="width:${percent}%"></div></div>`;
      };
      try{
        if(file.size>2147483648)throw new Error('Maximum file size is 2 GB.');
        const identity=await fileIdentity(file);
        context.stage='start';
        let r=await legacy('upload.start',{batch:batchId,name:file.name,size:file.size,identity});
        context.mediaId=r.id;
        if(r.offset>0&&!await verifyUploadPrefix(file,r.pieces)){
          toast('Saved bytes differ from this file. Starting a separate upload.');
          r=await legacy('upload.start',{batch:batchId,name:file.name,size:file.size,identity,restart:true});context.mediaId=r.id;
        }
        await resumeManifest(r.id,{batch:batchId,name:file.name,size:file.size,identity});
        offset=r.offset;context.stage='transfer';report(offset);
        while(offset<file.size){
          let sent=false;
          for(let retry=0;retry<3&&!sent;retry++){
            try{
              const chunk=file.slice(offset,offset+4194304);
              let response;try{response=await fetch('api.php?action=upload.chunk&id='+r.id,{method:'POST',headers:{'X-CSRF-Token':auth.csrf,'X-Upload-Offset':String(offset),'Content-Type':'application/octet-stream'},body:chunk});}catch(error){throw requestError(error.message||'The server could not be reached.','api.php','upload.chunk');}
              let body;try{body=await response.json();}catch{throw requestError('The server returned an unreadable upload response.','api.php','upload.chunk',response.status);}
              if(!response.ok)throw requestError(body.error||'The file transfer could not be completed.','api.php','upload.chunk',response.status);
              offset=body.offset;sent=true;
            }catch(error){
              if(retry===2||[401,428].includes(error.status))throw error;
              await new Promise(resolve=>setTimeout(resolve,600));
              const position=await legacy('upload.offset',undefined,'&id='+r.id);
              offset=position.offset;if(offset>=file.size)sent=true;
            }
          }
          report(offset);
        }
        context.stage='validation';report(file.size,'Validating');
        await legacy('upload.finish',{id:r.id,automatic:true});uploaded=true;
      }catch(error){
        if([401,428].includes(error.status))throw error;
        if(context.stage==='validation'&&context.mediaId){
          // A failed response can follow a successful commit or queue operation.
          // Read the file state once; never retry upload.finish automatically.
          let confirmedFile=null;
          try{snapshot=await api('batch',undefined,'&id='+batchId);confirmedFile=snapshot.files.find(item=>Number(item.id)===Number(context.mediaId));context.fileStatus=confirmedFile?.status||'';}catch{}
          uploaded=['ready','queued','processing','done'].includes(context.fileStatus);
          if(uploaded){
            if(context.fileStatus==='ready'&&!confirmedFile?.auto_wait_until){
              context.stage='processing';
              addUploadIssue(context,error,'Your file is uploaded and validated. Resolve the error above, then use Process all files in this batch to start processing. Do not upload another copy.');
              toast(file.name+': uploaded; processing needs attention.',true);
            }
          }else{
            const advice=context.fileStatus==='uploading'&&offset>=file.size
              ? 'The transfer reached 100%, but validation did not finish. Resolve the error above, then choose this same file in this batch to retry validation using the saved upload.'
              : context.fileStatus==='failed'
                ? 'The server could not validate this file. Check the error and its batch status before selecting the file again.'
                : 'The server could not confirm whether this file was saved. Refresh or reopen this batch before selecting it again to avoid creating another copy.';
            addUploadIssue(context,error,advice);
          }
        }else{
          const advice=context.stage==='transfer'
            ? 'Resolve the error above and check this batch. If the file is still uploading, choose the same file to resume from the last saved position.'
            : 'File transfer did not start. Resolve the error above and refresh this batch before selecting the file again.';
          addUploadIssue(context,error,advice);
        }
        if(!uploaded){failed++;toast(file.name+': '+error.message,true);}
      }
      if(uploaded){
        await resumeManifest(context.mediaId,null);
        successful.push(context.mediaId);checked.add(context.mediaId);
        // Refresh errors must not turn a confirmed upload into a failed upload.
        await refresh(snapshot);
      }
    }
  }catch(error){
    if(!opened){failed=incoming.length;addUploadIssue({batch:batchId,name:'Batch upload',stage:'start'},error,'The batch could not be prepared and file transfer did not start. Resolve the error above, then try again.');}
    throw error;
  }finally{
    await api('batch.uploading',{id:batchId,active:false}).catch(()=>{});
    uploading=false;
    if($('#files-input'))$('#files-input').disabled=false;
    await refresh();
    if(batch?.id===batchId&&view==='batch'){
      if(successful.length)step=3;
      renderBatch();
      if($('#next-review'))$('#next-review').disabled=!files.some(f=>f.kind);
      if($('#upload-progress'))$('#upload-progress').textContent=failed?`${successful.length} uploaded; ${failed} need attention. See the details above.`:`${successful.length} files uploaded. Processing status is shown below.`;
    }
    if(statusAuthError)throw statusAuthError;
  }
}
window.addEventListener('hashchange',()=>act(route));window.addEventListener('beforeunload',e=>{if(uploading||dirty){e.preventDefault();e.returnValue='';}});
setInterval(async()=>{if(polling||uploading||!auth.user||view!=='batch')return;polling=true;try{await refreshBatch();}catch(e){if(e.status===401){auth.user=null;await init();}else if($('#worker-status'))$('#worker-status').textContent='Reconnecting…';}finally{polling=false;}},900);
setInterval(async()=>{if(!auth.user||!state||uploading||view==='batch')return;try{const r=await api('usage');state.account=r.account;updateUsage();}catch{}},15000);
setInterval(()=>{if(auth.user&&!uploading)void refreshExperience().catch(()=>{});},10000);
init();
