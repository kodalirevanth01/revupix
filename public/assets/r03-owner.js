'use strict';
let r03OwnerRevision=0;
let r03Directory={kind:'accounts',q:'',filter:'all',page:1,size:25,organization_id:''};
const r03OwnerText=value=>esc(value??'');
const r03OwnerBool=value=>value===true||value===1||value==='1';
const r03OwnerNum=value=>number(Number(value||0));
function r03OwnerNav(tab){
  return '<nav aria-label="Administration" class="desk-tabs">'+adminSections.map(([id,label])=>'<a href="#admin/'+id+'"'+(tab===id?' aria-current="page"':'')+'>'+r03OwnerText(label)+'</a>').join('')+'</nav>';
}
function r03OwnerCurrent(host,revision){return host.isConnected&&revision===r03OwnerRevision;}
async function renderR03Owner(tab){
  if(!r03OwnerBool(state.account?.is_owner))throw new Error('SaaS owner access required.');
  const revision=++r03OwnerRevision;
  $('#main').innerHTML=heading('Owner workspace','Manage the platform, creators, organizations and processing.')+'<div class="desk-view admin-desk">'+r03OwnerNav(tab)+'<div id="r03-owner-body" aria-live="polite"><p role="status">Loading owner workspace...</p></div></div>';
  const host=$('#r03-owner-body');
  try{
    if(tab==='users'||tab==='grants'){
      const grants=tab==='grants';
      if(grants)r03Directory.filter='grant';else if(r03Directory.filter==='grant')r03Directory.filter='all';
      return await r03LoadDirectory(host,revision,grants);
    }
    const data=await api('admin.r03.overview');
    if(!r03OwnerCurrent(host,revision))return;
    if(tab==='runtime')r03RenderRuntime(host,data);else if(tab==='appearance')r03RenderAppearance(host,data);else r03RenderOverview(host,data);
  }catch(error){if(r03OwnerCurrent(host,revision)){host.innerHTML='<p role="alert">'+r03OwnerText(error.message)+'</p><button id="r03-retry">Retry</button>';$('#r03-retry').onclick=()=>renderR03Owner(tab);}}
}
function r03OwnerMetric(label,value,detail){
  return '<div class="stat"><span>'+r03OwnerText(label)+'</span><strong>'+r03OwnerText(value)+'</strong><small>'+r03OwnerText(detail)+'</small></div>';
}
function r03RenderOverview(host,d){
  const a=d.accounts,w=d.workers;
  const metrics=[['Accounts',r03OwnerNum(a.total),r03OwnerNum(a.active)+' active / '+r03OwnerNum(a.suspended)+' suspended'],['Organizations',r03OwnerNum(d.organizations),r03OwnerNum(a.organization_creators)+' organization creators'],['Individual creators',r03OwnerNum(a.creators),'Personal workspaces'],['Active grants',r03OwnerNum(d.grants),'Complimentary access'],['Cleanup jobs',r03OwnerNum(d.cleanup.completed),r03OwnerNum(d.cleanup.failed)+' failed'],['Brand exports',r03OwnerNum(d.brand.completed),r03OwnerNum(d.brand.failed)+' failed'],['Storage available',bytes(d.disk_free||0),'Of '+bytes(d.disk_total||0)+' on the server volume'],['Support requests',r03OwnerNum(d.support_open),r03OwnerNum(d.email_failed)+' failed email notifications']];
  const shortcuts=[['users','Accounts & organizations'],['grants','Complimentary grants'],['runtime','Worker configuration'],['appearance','Appearance'],['settings','Product and limits'],['plans','Plans and payments'],['brand','Brand and website'],['backups','Backup and restore'],['release','Launch checks'],['audit','Audit activity']];
  const rows=d.events.map(e=>'<tr><td>'+r03OwnerText(e.event)+'</td><td>'+r03OwnerText(e.actor||'System')+'</td><td>'+r03OwnerText(niceDate(e.created_at))+'</td></tr>').join('');
  const rev=d.revenue.map(v=>'<tr><td>'+r03OwnerText(v.currency)+'</td><td>'+r03OwnerText(money(Number(v.net_minor),v.currency))+'</td><td>'+r03OwnerNum(v.invoices)+'</td></tr>').join('');
  const checks=Object.values(d.readiness||{}).map(c=>'<tr><td>'+r03OwnerText(c.label)+'</td><td>'+ (c.ready?'Ready':'Needs attention')+(c.optional?' (optional)':'')+'</td></tr>').join('');
  host.innerHTML='<div class="stats-grid operations-stats">'+metrics.map(m=>r03OwnerMetric(...m)).join('')+'</div>'+viewPanel('Manage your SaaS','<div class="actions">'+shortcuts.map(([id,label])=>'<a class="button" href="#admin/'+id+'">'+r03OwnerText(label)+'</a>').join('')+'<a class="button" href="#email-settings/platform">Email settings</a><a class="button" href="#operations">Operations</a><a class="button" href="#support/all">Customer support</a></div>')+
    viewPanel('Processing services','<p>Cleanup: '+(w.cleanup_online?'Online':'Offline')+' · Branding: '+(w.branding_online?'Online':'Offline')+' · Queue: '+(w.paused?'Paused':'Enabled')+'</p><p>Cleanup: '+r03OwnerNum(d.cleanup.queued)+' queued / '+r03OwnerNum(d.cleanup.running)+' running. Branding: '+r03OwnerNum(d.brand.queued)+' queued / '+r03OwnerNum(d.brand.running)+' running.</p>','<a class="button" href="#admin/runtime">Configure processing</a>')+
    viewPanel('Recorded invoice receipts',rev?viewTable(['Currency','Paid less recorded refunds','Invoices'],rev)+'<p class="note">Lifetime reconciled invoice records; not profit or a live bank balance. Currencies are not combined.</p>':'<p>No paid invoice records yet.</p>')+
    viewPanel('Launch readiness',viewTable(['Check','Status'],checks))+
    viewPanel('Recent administrative activity',rows?viewTable(['Event','Actor','Date'],rows):'<p>No activity yet.</p>','<a class="button" href="#admin/audit">All activity</a>');
}
function r03GrantLabel(row){
  if(!r03OwnerBool(row.grant_active))return row.manual_plan_id?'Expired / inactive':'No individual grant';
  const unlimited=Number(row.grant_videos)===-1&&String(row.grant_slug||'').startsWith('r03-complimentary-');
  return (unlimited?'Unlimited videos':(row.grant_slug?.startsWith('r03-complimentary-')?r03OwnerNum(row.grant_videos)+' videos / month':(row.grant_plan||'Complimentary access')))+(row.manual_plan_until?' until '+niceDate(row.manual_plan_until):' - no expiry');
}
function r03Role(row){
  if(r03OwnerBool(row.is_owner))return 'SaaS owner';
  if(row.role==='admin')return 'Platform administrator';
  if(!row.org_id)return 'Individual creator';
  return Number(row.organization_owner)===Number(row.id)?'Organization owner':'Organization creator';
}
function r03DirectoryFilters(kind,grants){
  if(grants)return [['grant','Active complimentary grants']];
  return kind==='accounts'?[['all','All accounts'],['active','Active'],['suspended','Suspended'],['creator','Individual creators'],['organization_owner','Organization owners'],['organization_creator','Organization creators'],['staff','Platform staff'],['grant','Personal grants']]:[['all','All organizations'],['grant','Active grants']];
}
async function r03LoadDirectory(host,revision,grants){
  if(!r03OwnerCurrent(host,revision))return;
  const q=new URLSearchParams(r03Directory);
  const data=await api('admin.r03.directory',undefined,'&'+q.toString());
  if(!r03OwnerCurrent(host,revision))return;
  Object.assign(r03Directory,{page:data.page,filter:data.filter,q:data.q,size:data.size});
  const company=data.kind==='organizations';
  const filters=(r03Directory.organization_id?'<p class="note">Members of organization ID '+Number(r03Directory.organization_id)+' · Clear search to see every account.</p>':'')+'<form class="admin-form" id="r03-directory-search"><div class="field-grid">'+selectField('Directory','kind',[['accounts','Accounts'],['organizations','Organizations']],data.kind)+field('Search name, email or ID','q',data.q,'search','maxlength="100" autocomplete="off"')+selectField('Filter','filter',r03DirectoryFilters(data.kind,grants),data.filter)+selectField('Page size','size',[[10,'10'],[25,'25'],[50,'50'],[100,'100']],data.size)+'</div><div class="actions"><button class="primary">Search</button><button type="button" id="r03-clear-search">Clear search</button></div></form>';
  const rows=data.rows.map(row=>{
    const id=Number(row.id);
    if(company){
      return '<tr><td><strong>'+r03OwnerText(row.name)+'</strong><small>ID '+id+'</small><small>'+r03OwnerText(row.owner_email||'')+'</small></td><td>'+r03OwnerText(row.owner_name||'Unknown')+'</td><td>'+r03OwnerNum(row.member_count)+' members + '+r03OwnerNum(row.pending_count)+' pending / '+r03OwnerNum(row.effective_seats)+' seats</td><td>'+r03OwnerText(r03GrantLabel(row))+'</td><td><div class="table-actions"><button data-r03="member" data-id="'+id+'">Add creator</button><button data-r03="grant" data-id="'+id+'">Manage grant</button><button data-r03="members" data-id="'+id+'">Find members</button></div></td></tr>';
    }
    const owner=r03OwnerBool(row.is_owner),active=r03OwnerBool(row.active);
    const actions=owner?'<small>Protected owner</small>':'<div class="table-actions"><button data-r03="status" data-id="'+id+'">'+(active?'Suspend':'Activate')+'</button>'+(active?'<button data-r03="reset" data-id="'+id+'">Reset login</button>':'')+'<button data-r03="limits" data-id="'+id+'">Limits</button>'+(!row.org_id&&row.role==='user'?'<button data-r03="grant" data-id="'+id+'">Manage grant</button>':'')+'</div>';
    return '<tr><td><strong>'+r03OwnerText(row.name)+'</strong><small>'+r03OwnerText(row.email)+'</small><small>ID '+id+'</small></td><td>'+r03OwnerText(r03Role(row))+(row.organization_name?'<small>'+r03OwnerText(row.organization_name)+'</small>':'')+'</td><td>'+(active?'Active':'Suspended')+'<small>'+(row.email_verified_at?'Email verified':'Email unverified')+'</small></td><td>'+r03OwnerText(row.org_id?'Organization entitlement':r03GrantLabel(row))+'<small>Cleanup storage '+r03OwnerText(bytes(row.cleanup_bytes||0))+'</small></td><td>'+actions+'</td></tr>';
  }).join('');
  const paging='<div class="actions"><button id="r03-prev"'+(data.page<=1?' disabled':'')+'>Previous</button><span>Page '+data.page+' of '+data.pages+' · '+r03OwnerNum(data.total)+' results</span><button id="r03-next"'+(data.page>=data.pages?' disabled':'')+'>Next</button></div>';
  host.innerHTML=viewPanel(grants?'Complimentary access':'Accounts and organizations',filters+(rows?viewTable(company?['Organization','Owner','Membership','Grant','Actions']:['Account','Workspace','Status','Access / storage','Actions'],rows):'<p role="status">No matching records.</p>')+paging,grants?'':'<button class="primary" id="r03-create">Create account</button>')+(grants?viewPanel('Grant policy','<p>Use the Accounts directory to find any eligible personal creator or organization. Unlimited grants remove the video credit cap, not disk, duration, resolution or concurrent-job limits. They do not cancel subscriptions. Revocation restores the existing paid or free entitlement.</p><a class="button" href="#admin/users">Find recipients</a>'):'');
  const form=$('#r03-directory-search');
  const reload=()=>r03LoadDirectory(host,++r03OwnerRevision,grants).catch(e=>toast(e.message,true));
  form.elements.kind.onchange=()=>{r03Directory.kind=form.elements.kind.value;r03Directory.organization_id='';r03Directory.q=form.elements.q.value;r03Directory.filter=grants?'grant':'all';r03Directory.page=1;reload();};
  form.onsubmit=e=>{e.preventDefault();Object.assign(r03Directory,{q:form.elements.q.value,kind:form.elements.kind.value,filter:form.elements.filter.value,size:Number(form.elements.size.value),page:1});reload();};
  $('#r03-clear-search').onclick=()=>{r03Directory.q='';r03Directory.organization_id='';r03Directory.filter=grants?'grant':'all';r03Directory.page=1;reload();};
  $('#r03-prev').onclick=()=>{r03Directory.page=Math.max(1,data.page-1);reload();};
  $('#r03-next').onclick=()=>{r03Directory.page=Math.min(data.pages,data.page+1);reload();};
  if($('#r03-create'))$('#r03-create').onclick=()=>r03CreateAccount(null);
  for(const b of host.querySelectorAll('[data-r03]'))b.onclick=()=>{
    const row=data.rows.find(item=>Number(item.id)===Number(b.dataset.id));if(!row)return;
    if(b.dataset.r03==='member')return r03CreateAccount(row);
    if(b.dataset.r03==='grant')return r03GrantDialog(row,company);
    if(b.dataset.r03==='status')return r03AccountStatus(row);
    if(b.dataset.r03==='reset')return r03ResetAccount(row);
    if(b.dataset.r03==='limits')return r03AccountLimits(row);
    if(b.dataset.r03==='members'){r03Directory.kind='accounts';r03Directory.q='';r03Directory.organization_id=String(row.id);r03Directory.filter='all';r03Directory.page=1;location.hash='#admin/users';if(!grants)reload();}
  };
}
function r03Refresh(){return renderR03Owner(location.hash.includes('/grants')?'grants':location.hash.includes('/runtime')?'runtime':'users');}
function r03Credentials(result){
  if(!result.password)return;
  const dlg=document.createElement('dialog');dlg.setAttribute('aria-label','New sign-in credentials');
  dlg.innerHTML='<h2>New sign-in credentials</h2><p>Copy these details now. Send them to the recipient only over a trusted private channel. Ask the recipient to change this password immediately.</p>'+field('Email','email',result.email,'text','readonly')+field('Initial password','password',result.password,'text','readonly autocomplete="off"')+'<p class="note">This password is displayed once. The older account model does not enforce first-login password change.</p><div class="actions"><button type="button" class="primary">Close</button></div>';
  document.body.append(dlg);
  dlg.querySelector('button').onclick=()=>dlg.close();
  dlg.addEventListener('close',()=>{const pass=dlg.querySelector('[name=password]');if(pass)pass.value='';result.password='';dlg.remove();},{once:true});
  dlg.showModal();
}
function r03CreateAccount(org){
  modal('Create account','<p class="note">A unique generated password is displayed once. Organization owners are not platform administrators.</p>'+field('Full name','name','','text','required maxlength="100"')+field('Email','email','','email','required maxlength="190"')+selectField('Workspace','workspace',[['creator','Individual creator'],['organization','New organization owner'],['member','Creator in existing organization']],org?'member':'creator')+'<div id="r03-new-org">'+field('Organization name','organization_name','','text','maxlength="150"')+'</div><div id="r03-org-id">'+field('Organization ID','organization_id',org?.id||'','number','min="1"')+'</div>'+checkbox('I have independently verified this email address','verified',false)+passwordConfirmation,'Create account',async d=>{
    const result=await api('admin.r03.create',d);await r03Refresh();setTimeout(()=>r03Credentials(result),0);
  });
  const form=$('#dialog-form');
  const sync=()=>{for(const [key,show] of [['r03-new-org',form.elements.workspace.value==='organization'],['r03-org-id',form.elements.workspace.value==='member']]){const block=$('#'+key);block.hidden=!show;for(const input of block.querySelectorAll('input')){input.disabled=!show;input.required=show;}}};
  form.elements.workspace.onchange=sync;sync();
}
function r03AccountStatus(row){
  const active=!r03OwnerBool(row.active);
  modal((active?'Activate ':'Suspend ')+row.name,'<p>'+(active?'Restore sign-in access.':'Revoke existing sign-in sessions and device keys. Running jobs may finish; new jobs will not start.')+'</p>'+passwordConfirmation,active?'Activate':'Suspend',async d=>{await api('admin.r03.status',{...d,id:Number(row.id),active});await r03Refresh();toast('Account updated.');});
}
function r03ResetAccount(row){
  modal('Reset login - '+row.name,'<p>Create a random password and revoke previous sessions and device keys. Existing MFA remains enabled.</p>'+passwordConfirmation,'Reset login',async d=>{const result=await api('admin.r03.reset',{...d,id:Number(row.id)});await r03Refresh();setTimeout(()=>r03Credentials(result),0);});
}
function r03AccountLimits(row){
  modal('Account limits - '+row.name,'<p class="note">Blank values inherit site settings. A grant or paid plan overrides the daily allowance. Storage remains limited. Reducing retention can expire old files after the normal cleanup policy.</p>'+field('Free videos per day','video_limit',Number(row.video_limit)===-1?'':row.video_limit??'','number','min="0" max="2147483647"')+checkbox('Unlimited daily free videos','unlimited_daily',Number(row.video_limit)===-1)+field('Saved free videos (0 = unlimited)','retained_videos_override',row.retained_videos_override??'','number','min="0" max="2147483647"')+checkbox('Exclude from shared IP allowance','free_ip_exempt',r03OwnerBool(row.free_ip_exempt))+field('Storage override GB','storage_gb',row.storage_limit?Math.floor(Number(row.storage_limit)/1073741824):'','number','min="1" max="1000000"')+checkbox('Email verified','verified',!!row.email_verified_at)+passwordConfirmation,'Save limits',async d=>{await api('admin.r03.limits',{...d,id:Number(row.id)});await r03Refresh();toast('Account limits saved.');});
}
function r03GrantDialog(row,company){
  const modes=[['finite','Finite monthly videos'],['unlimited','Unlimited videos'],...(row.manual_plan_id?[['revoke','Revoke complimentary access']]:[])];
  modal('Complimentary access - '+row.name,'<p class="note">An organization shares the allowance across all its members. A grant does not cancel a paid subscription. Storage limits still apply.</p>'+selectField('Grant mode','mode',modes,row.grant_active&&Number(row.grant_videos)===-1?'unlimited':'finite')+'<div id="r03-grant-details"><div id="r03-finite">'+field('Monthly videos','videos',Math.max(1,Number(row.grant_videos)>0?Number(row.grant_videos):5000),'number','min="1" max="100000000" required')+'</div>'+(company?field('Seats including pending invitations','seats',Math.max(Number(row.seat_limit||5),Number(row.member_count||0)+Number(row.pending_count||0)),'number','min="1" max="1000" required'):'')+field('Days (0 = no expiry)','days',row.grant_active&&row.manual_plan_until?Math.max(1,Math.ceil((Date.parse(String(row.manual_plan_until).replace(' ','T')+'Z')-Date.now())/86400000)):0,'number','min="0" max="3650" required')+field('Maximum video seconds','max_video_seconds',Number(row.grant_seconds)||3600,'number','min="1" max="21600" required')+field('Maximum video edge (px)','max_video_dimension',Number(row.grant_dimension)||3840,'number','min="64" max="7680" required')+field('Concurrent tasks per member','max_concurrent',Number(row.grant_concurrent)||1,'number','min="1" max="4" required')+'</div>'+field('Audit reason','reason','','text','minlength="3" maxlength="500" required')+passwordConfirmation,'Save access',async d=>{await api('admin.r03.grant',{...d,target:company?'organization':'user',id:Number(row.id)});await r03Refresh();toast('Complimentary access updated.');});
  const form=$('#dialog-form');
  const sync=()=>{const revoke=form.elements.mode.value==='revoke',finite=form.elements.mode.value==='finite';const group=$('#r03-grant-details');group.hidden=revoke;for(const input of group.querySelectorAll('input'))input.disabled=revoke;$('#r03-finite').hidden=!finite;form.elements.videos.disabled=!finite;};
  form.elements.mode.onchange=sync;sync();
}
function r03RenderRuntime(host,d){
  const w=d.workers;
  const rows=Object.entries(d.paths||{}).map(([key,value])=>'<tr><td>'+r03OwnerText(key)+'</td><td><code>'+r03OwnerText(value.path||'Not configured')+'</code></td><td>'+(value.present?'File present':'Check path')+'</td></tr>').join('');
  host.innerHTML=viewPanel('Processing controls','<form class="admin-form" id="r03-runtime-form">'+checkbox('Pause new processing jobs', 'paused',w.paused)+'<div class="field-grid">'+field('Brand export worker slots','brand_slots',w.brand_slots,'number','min="1" max="4" required')+field('Cleanup encoder threads','encoder_threads',w.encoder_threads,'number','min="1" max="16" required')+field('Minimum free disk GB','minimum_free_gb',w.minimum_free_gb,'number','min="0" max="10000" required')+field('Maximum retry attempts','retry_limit',w.retry_limit,'number','min="1" max="5" required')+'</div><p class="note">This version runs one cleanup worker; branding export slots are adjustable. A separate branding task slot may also run. Start at one export slot and one encoder thread on a small server. Pausing the queue does not stop active jobs.</p><button class="primary">Save processing settings</button></form>')+viewPanel('Executable paths',viewTable(['Component','Configured path','File check'],rows)+'<p class="note">These checks only show file presence. Run bin/diagnose-media.php on the server to verify executable permissions, codecs and media libraries. Executable paths remain server-admin configuration.</p>')+viewPanel('Operations','<p>Use Operations to inspect failures, queue health, notifications and cleanup. Use Backups to preserve data before upgrades.</p><div class="actions"><a class="button" href="#operations">Operations</a><a class="button" href="#admin/backups">Backups</a></div>');
  $('#r03-runtime-form').onsubmit=e=>{e.preventDefault();const values=formValues(e.target);modal('Confirm processing settings',passwordConfirmation,'Save',async d=>{await api('admin.r03.runtime',{...values,...d});await renderR03Owner('runtime');toast('Processing settings saved.');});};
}

function r03RenderAppearance(host,d){
  host.innerHTML=viewPanel('Default site appearance','<form class="admin-form" id="r03-appearance-form">'+selectField('Default theme','theme',[['paper','Paper - light'],['ivory','Ivory - warm light'],['midnight','Midnight - dark']],d.theme||'midnight')+'<p class="note">This sets the default palette for the entire installation. A visitor can choose a different appearance in their own browser. Brand logos and accent colors are managed separately in Brand &amp; website.</p><button class="primary">Save default theme</button></form>')+viewPanel('Personal appearance','<div data-theme-picker></div><p class="note">Choose Site default to use the owner preference.</p>');
  window.RevupixTheme?.mount();
  $('#r03-appearance-form').onsubmit=e=>{e.preventDefault();const values=formValues(e.target);modal('Confirm default appearance',passwordConfirmation,'Save',async auth=>{const result=await api('admin.r03.appearance',{...values,...auth});window.RevupixTheme?.setDefault(result.theme);toast('Default appearance saved.');await renderR03Owner('appearance');});};
}
