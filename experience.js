'use strict';
let inboxUnread=0,queueSnapshot=null,projectQuery='',projectFilter='all';
function qualityHTML(f){const q=f.quality;if(!q)return '';return `<details class="result-report quality-report"><summary>${q.status==='clear'?'Visual samples checked':q.status==='review'?'Review recommended':'Visual check incomplete'}</summary><div class="details-body"><p>${number(q.sample_count)} sample frames checked${q.retry==='improved'?' · Improved by an automatic retry':q.retry==='original_kept'?' · First result retained after retry':''}.</p>${(q.issues||[]).map(x=>`<p>${esc(x)}</p>`).join('')}<p class="note">${esc(q.scope||'Visual checks are conservative and cannot identify every defect.')} ${q.watermark_checked?'':'Supported-mark verification was not available for this result.'}</p></div></details>`;}
function reportProblem(id = 0, defaults = {}) {
  modal(defaults.category === 'billing' ? 'Ask about a plan' : 'New support request',
    `${id ? '<p>We’ll attach the file’s processing details to this conversation.</p>' : ''}${field('Subject','subject',defaults.subject || '','text','required maxlength="160"')}${selectField('Category','category',[['quality','Visual quality'],['watermark','Remaining watermark'],['processing','Processing'],['billing','Billing'],['account','Account'],['other','Other']],defaults.category || (id ? 'quality' : 'other'))}<label>Message<textarea name="body" rows="5" minlength="10" maxlength="5000" required></textarea></label>`,
    'Send request', async data => {
      await api('support.create', {...data, media_id:id});
      toast('Request sent. You can follow the conversation in Support.');
      if (view === 'support') await renderSupport();
    });
}
function bindSupportButtons(){$$('[data-report]').forEach(b=>b.onclick=()=>reportProblem(Number(b.dataset.report)));}
async function renderNotifications() {
  const data = await api('notifications');
  const action = data.unread ? '<button id="read-all">Mark all read</button>' : '';
  const openLabel = {batch:'View batch', storage:'View storage', billing:'View billing', support:'View request'};
  const notices = data.items.map(n => `<article class="desk-notice${n.read_at ? '' : ' desk-unread'}">
    <div><div class="desk-notice-meta"><span>${esc(n.kind)}</span><time>${esc(niceDate(n.created_at))}</time>${n.read_at ? '' : '<span class="desk-pill">Unread</span>'}</div>
    <h2>${esc(n.title)}</h2><p>${esc(n.body)}</p></div><button data-open-notice="${Number(n.id)}" data-link="${esc(n.link)}">${esc(openLabel[n.kind] || 'Open update')}</button></article>`).join('');
  $('#main').innerHTML = heading('Notifications', 'Batch updates, billing changes and replies from support.', action) + `<div class="desk-view">
    ${notices ? `<section class="desk-panel desk-notices" aria-label="Recent updates">${notices}</section>` : `<div class="desk-empty"><h3>You’re all caught up</h3><p>Your next batch update or support reply will appear here.</p></div>`}</div>`;
  on('#read-all', 'click', () => act(async () => {
    await api('notifications.read', {});
    await renderNotifications();
    await refreshExperience();
  }));
  $$('[data-open-notice]').forEach(button => button.onclick = () => act(async () => {
    await api('notifications.read', {id:Number(button.dataset.openNotice)});
    navigate(button.dataset.link.slice(1));
    await refreshExperience();
  }));
}
async function refreshExperience() {
  if (!auth.user || !state) return;
  const uid = state.user.id;
  const data = await api('notifications');
  if (!state || state.user.id !== uid) return;
  inboxUnread = data.unread;
  const badge = $('#notification-count');
  if (badge) { badge.textContent = inboxUnread ? number(inboxUnread) : ''; badge.hidden = !inboxUnread; }
  if (data.engines) {
    state.engines = data.engines;
    state.worker = Boolean(data.engines.cleanup?.online);
    worker(state.worker, data.engines);
  }
  if (view === 'batch') { queueSnapshot = await api('queue.state'); renderQueueBanner(); }
}
function renderQueueBanner(){const host=$('#queue-banner');if(!host||!queueSnapshot)return;const own=queueSnapshot.jobs.filter(j=>j.batch_id===batch?.id);const waiting=own.find(j=>j.status==='queued');host.innerHTML=queueSnapshot.reason?`<div class="notice">${esc(queueSnapshot.reason)}</div>`:waiting?`<div class="queue-banner"><span>${waiting.available_at&&new Date(waiting.available_at.replace(' ','T')+'Z')>new Date()?'Retry scheduled '+niceDate(waiting.available_at):'Next file: queue position '+number(waiting.position)}</span><span>${number(queueSnapshot.waiting)} jobs waiting on the server · ${queueSnapshot.worker?'worker online':'waiting for worker'}</span></div>`:'';}
async function renderSupport() {
  const admin = state.user.role === 'admin';
  const staff = admin && location.hash.includes('/all');
  const requested = location.hash;
  const data = await api('support', undefined, staff ? '&staff=1' : '');
  if (location.hash !== requested) return;
  const scopes = admin ? `<nav class="desk-tabs" aria-label="Support requests"><a href="#support"${staff ? '' : ' aria-current="page"'}>My requests</a><a href="#support/all"${staff ? ' aria-current="page"' : ''}>All customers</a></nav>` : '';
  const counts = ['open','waiting','closed'].map(status => [status,data.tickets.filter(t => t.status === status).length]);
  const stats = counts.map(([status,count]) => `<div class="rx-mini-stat"><span>${{open:'Open requests',waiting:'Waiting for a reply',closed:'Resolved'}[status]}</span><strong>${number(count)}</strong></div>`).join('');
  const help = [
    ['downloads','library','Find an export','Download, compare and report a specific result.'],
    ['team','team','Manage your team','Set up an organization, invitations and roles.'],
    ['workflows','workflows','Automate repeat work','Save your cleanup, branding and output choices.'],
    ['brand/knowledge','support','Studio guides','Browse the built-in help and how-to guides.'],
  ].map(([route,icon,title,copy]) => `<a class="rx-help-card" href="#${route}"><span class="rx-feature-icon">${typeof studioIcon==='function'?studioIcon(icon):''}</span><strong>${title}</strong><p>${copy}</p><span class="rx-text-link">Open guide <span aria-hidden="true">↗</span></span></a>`).join('');
  $('#main').innerHTML = heading('Support', 'A clear answer, and a place to keep the conversation.', '<button class="primary" id="new-ticket">New request</button>') +
    `<div class="desk-view rx-support"><section class="rx-help-grid" aria-label="Common tasks">${help}</section>${scopes}
    <div class="rx-mini-stats" aria-label="Request summary">${stats}</div>
    <section class="desk-panel"><div class="desk-section"><h2>${staff ? 'Customer conversations' : 'Your conversations'}</h2><span class="desk-meta">${number(data.tickets.length)} recent requests</span></div>
    ${data.tickets.length ? `<div class="rx-filter-row"><label class="rx-search">Search requests<input id="support-search" type="search" placeholder="Subject, category or customer" autocomplete="off"></label><label>Status<select id="support-filter"><option value="all">All requests</option><option value="open">Open</option><option value="waiting">Waiting</option><option value="closed">Resolved</option></select></label></div>` : ''}
    <div id="support-results"></div></section><div id="ticket-detail"></div>
    <aside class="rx-inline-tip"><strong>Need help with an export?</strong><p>Open Results, choose <strong>More</strong>, then <strong>Report a problem</strong>. The request will include the file’s processing details.</p><a href="#downloads">Browse results ↗</a></aside></div>`;
  const paint = () => {
    const query = ($('#support-search')?.value || '').trim().toLocaleLowerCase();
    const filter = $('#support-filter')?.value || 'all';
    const list = data.tickets.filter(t => (filter === 'all' || t.status === filter) && `${t.subject} ${t.category} ${t.customer}`.toLocaleLowerCase().includes(query));
    $('#support-results').innerHTML = list.length ? viewTable(staff ? ['Request','Status','Customer','Updated'] : ['Request','Status','Updated'], list.map(t => `<tr><td><button class="desk-table-link" data-ticket="${Number(t.id)}">${esc(t.subject)}</button><small>#${Number(t.id)} · ${esc(t.category)}</small></td><td><span class="rx-status rx-status-${['open','waiting','closed'].includes(t.status)?t.status:'open'}">${esc(t.status === 'closed' ? 'Resolved' : t.status)}</span></td>${staff?`<td>${esc(t.customer)}</td>`:''}<td>${esc(niceDate(t.updated_at))}</td></tr>`).join('')) :
      `<div class="rx-empty"><span class="rx-empty-symbol" aria-hidden="true">${typeof studioIcon==='function'?studioIcon('support'):''}</span><h3>${data.tickets.length ? 'No matching requests' : staff ? 'No customer requests yet' : 'No open conversations yet'}</h3><p>${data.tickets.length ? 'Try another search or status.' : 'Send a request about your account, billing or a result. Replies and follow-ups will appear here.'}</p>${data.tickets.length ? '' : '<button id="start-conversation">Start a conversation</button>'}</div>`;
    $$('[data-ticket]').forEach(button => button.onclick = () => act(() => openTicket(Number(button.dataset.ticket), staff)));
    on('#start-conversation','click',() => reportProblem());
  };
  on('#new-ticket','click',() => reportProblem());
  on('#support-search','input',paint);
  on('#support-filter','change',paint);
  paint();
}
async function openTicket(id,staff){const t=await api('support.ticket',undefined,'&id='+id+(staff?'&staff=1':''));$('#ticket-detail').innerHTML=`<section class="panel"><div class="panel-body"><h2>#${t.id} · ${esc(t.subject)}</h2>${t.diagnostics?`<details><summary>Attached processing details</summary><pre class="diagnostics">${esc(JSON.stringify(t.diagnostics,null,2))}</pre></details>`:''}<div class="support-thread">${t.messages.map(m=>`<article class="support-message ${m.is_staff?'staff':''}"><strong>${m.is_staff?'Support team':'Customer'}</strong><time>${niceDate(m.created_at)}</time><p>${esc(m.body)}</p></article>`).join('')}</div><form id="ticket-reply" class="stack"><label>Reply<textarea name="body" rows="4" maxlength="5000" required></textarea></label>${selectField('Request status','status',[['open','Open'],['waiting','Waiting for customer'],['closed','Resolved / closed']],staff?'waiting':'open')}<button class="primary">Send reply</button></form></div></section>`;on('#ticket-reply','submit',e=>{e.preventDefault();act(async()=>{await api('support.reply',{...formValues(e.target),id,staff});await openTicket(id,staff);});});$('#ticket-detail').scrollIntoView({behavior:'smooth',block:'start'});}
async function appendAccountSecurity() {
  const security = $('#account-security');
  const preferences = $('#account-preferences');
  const s = await api('security.state');
  if (!security?.isConnected || !preferences?.isConnected) return;
  state.security = s;
  security.innerHTML = viewPanel('Two-factor authentication', `<p>${s.enabled ? 'Enabled. ' + number(s.recovery_remaining) + ' recovery codes remain.' : 'Use a six-digit authenticator code at sign-in.'}</p>
    <div class="desk-links">${s.enabled ? '<button id="recovery-codes">Replace recovery codes</button><button id="disable-mfa" class="quiet danger">Disable</button>' : '<button id="enable-mfa">Set up authenticator</button>'}</div>
    ${s.enabled ? '' : '<small class="desk-meta">Setup signs out other sessions and revokes device keys.</small>'}`);
  preferences.innerHTML = viewPanel('Email updates', `<p>Receive email when a batch is ready, your remaining video allowance is low or exhausted, or an administrator lowers your limit. Billing reminders and support replies are included.</p>
    <label class="desk-check"><input id="notify-email" type="checkbox" ${s.email_notifications ? 'checked' : ''}>Email me important updates</label><small class="desk-meta">Requires a verified email and enabled mail delivery.</small>`);
  on('#notify-email','change',event => act(async () => {
    const input = event.currentTarget;
    const next = input.checked;
    input.disabled = true;
    try {
      await api('notifications.preference', {email:next});
      toast('Email preference saved.');
    } catch (error) {
      input.checked = !next;
      throw error;
    } finally {
      input.disabled = false;
    }
  }));
 on('#enable-mfa','click',()=>modal('Set up your authenticator',passwordConfirmation,'Continue',async d=>{const setup=await api('security.enroll',d);setTimeout(()=>modal('Add this account to your authenticator',`<p>Choose “Enter setup key” in your authenticator. Use your email as the account name, Time based, 6 digits, 30 seconds.</p>${field('Setup key','secret',setup.secret,'text','readonly autocomplete="off"')}<p class="note">Keep this key private. Enter the current code below to finish setup within 10 minutes.</p>${field('Six-digit code','code','','text','inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" required')}`,'Enable protection',async answer=>{const r=await api('security.confirm',{confirm_password:d.confirm_password,code:answer.code});await renderAccount();showRecoveryCodes(r.recovery_codes);}),0);}));
 for(const [selector,action,title] of [['#disable-mfa','security.disable','Disable two-factor authentication'],['#recovery-codes','security.recovery','Replace recovery codes']])on(selector,'click',()=>modal(title,field('Current password','confirm_password','','password','autocomplete="current-password" required')+field('Fresh authenticator or recovery code','code','','text','autocomplete="one-time-code" required'),'Confirm',async d=>{const r=await api(action,d);await renderAccount();if(r.recovery_codes)showRecoveryCodes(r.recovery_codes);else toast('Two-factor authentication disabled.');}));
}
function showRecoveryCodes(codes){setTimeout(()=>modal('Save your recovery codes',`<p>Each code works once. These codes are shown only now. Store them somewhere private, outside this account.</p><pre class="recovery-codes">${esc(codes.join('\n'))}</pre>`,'Download codes',async()=>{const blob=new Blob([studioProductName()+' recovery codes\n\n'+codes.join('\n')],{type:'text/plain'});const url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download='studio-recovery-codes.txt';a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);}),0);}
function renderMfaLogin(){const host=$('.auth-form');if(!host){renderAuth();return;}host.innerHTML=`<div class="eyebrow">Secure sign-in</div><h2>One more step</h2><p>Enter a current authenticator code or an unused recovery code.</p><form id="mfa-login">${field('Verification code','code','','text','autocomplete="one-time-code" required autofocus')}<div id="mfa-error" class="form-error" role="alert"></div><button class="primary">Verify & open studio</button></form><button id="mfa-back" class="quiet">Use a different account</button>`;on('#mfa-login','submit',async e=>{e.preventDefault();const button=$('button',e.target);button.disabled=true;try{await legacy('login.mfa',formValues(e.target));await init();}catch(error){$('#mfa-error').textContent=error.message;button.disabled=false;}});on('#mfa-back','click',()=>act(async()=>{await legacy('login.cancel',{});renderAuth();}));}
async function appendInvoices() {
  const host = $('#billing-invoices');
  const {invoices} = await api('billing.invoices');
  if (!host?.isConnected) return;
  const rows = invoices.map(i => `<tr><td>${i.hosted_url ? `<a target="_blank" rel="noopener noreferrer" href="${esc(i.hosted_url)}">${esc(i.provider_invoice)}</a>` : esc(i.provider_invoice)}<small>${esc(i.provider)}</small></td>
    <td>${esc(i.status)}</td><td>${esc(money(i.amount_paid,i.currency))}</td><td>${esc(money(i.refunded_amount,i.currency))}</td><td>${niceDate(i.period_end) || '—'}</td></tr>`).join('');
  host.innerHTML = viewPanel('Invoices', rows ? viewTable(['Invoice','Status','Paid','Refunded','Coverage ends'], rows) : '<p class="desk-meta">Your invoices will appear here after your first payment.</p>');
}
function projectTools(){const heading=$('.section-head');if(!heading)return;heading.insertAdjacentHTML('afterend',`<div class="project-tools">${field('Search names and labels','project-search',projectQuery,'search','id="project-search" placeholder="Search your projects"')}${selectField('Status','project-filter',[['all','All projects'],['pending','Processing'],['completed','Ready'],['draft','Draft']],projectFilter)}</div>`);on('#project-search','input',e=>{projectQuery=e.target.value;filterProjects();});on('[name="project-filter"]','change',e=>{projectFilter=e.target.value;filterProjects();});$$('[data-project-edit]').forEach(b=>b.onclick=()=>{const p=state.batches.find(x=>x.id===Number(b.dataset.projectEdit));modal('Organize project',field('Project name','name',p.name,'text','required maxlength="120"')+field('Labels, separated by commas','labels',JSON.parse(p.labels_json||'[]').join(', '),'text','maxlength="200"')+'<p class="note">Up to eight labels. Organizing projects does not change the free 10-video retention policy.</p>','Save',async d=>{await api('project.save',{id:p.id,name:d.name,labels:d.labels.split(',').map(x=>x.trim()).filter(Boolean)});state=await api('bootstrap');renderHome();});});filterProjects();}
function filterProjects(){const query=projectQuery.toLocaleLowerCase().trim();$$('[data-project]').forEach(card=>{const p=state.batches.find(x=>x.id===Number(card.dataset.project));card.hidden=!(p.name+' '+(p.labels_json||'')).toLocaleLowerCase().includes(query)||(projectFilter==='pending'&&!Number(p.pending))||(projectFilter==='completed'&&!Number(p.completed))||(projectFilter==='draft'&&(Number(p.pending)||Number(p.completed)));});}
async function renderOperations() {
  const requested = location.hash;
  const d = await api('admin.operations');
  if (location.hash !== requested) return;
  const s = d.policies;
  const engines = d.engines || {cleanup:{online:d.worker},branding:{online:d.brand?.online},supervisor:{online:false},paused:s.queue_paused};
  state.engines = engines;
  state.worker = Boolean(engines.cleanup.online);
  worker(state.worker, engines);
  const storageTotal = Object.values(d.disk).reduce((sum, item) => sum + Number(item.bytes || 0), 0);
  const waiting = Number(d.queue.waiting) + Number(d.brand?.queued || 0);
  const running = Number(d.queue.running) + Number(d.brand?.processing || 0);
  const stats = [
    ['In queue',number(waiting),number(running) + ' processing now'],
    ['Completed · 24 hours',number(Number(d.timing.completed) + Number(d.brand?.completed_today || 0)),'Cleanup and branding exports'],
    ['Application files',bytes(storageTotal),'Media, working files and backups'],
    ['Host free space',d.disk_free == null ? 'Unavailable' : bytes(d.disk_free),'Shared host disk; account quota may differ'],
  ].map(([label,value,detail]) => `<div class="rx-metric"><span>${label}</span><strong>${value}</strong><small>${detail}</small></div>`).join('');
  const serviceCards = [['cleanup','Cleanup engine','Watermark removal and media repair'],['branding','Branding engine','Logos, captions and branded exports'],['supervisor','Worker supervisor','Keeps both processing engines running']].map(([key,title,copy]) => {
    const engine = engines[key] || {};
    return `<article class="rx-service-card"><div class="desk-section"><h3>${title}</h3><span class="rx-status ${engine.online ? 'rx-status-ready' : 'rx-status-waiting'}">${engine.online ? 'Online' : 'Offline'}</span></div><p>${copy}</p><small>${engine.last_seen ? 'Last heartbeat: ' + esc(niceDate(engine.last_seen)) : 'No heartbeat recorded yet'}</small></article>`;
  }).join('');
  const requirements = Object.values(d.runtime || {});
  const missing = requirements.filter(c => !c.ready && !c.optional);
  const controls = (rows) => rows.map(([key,label,min,max]) => field(label,key,s[key],'number',`min="${min}" max="${max}" required`)).join('');
  const storageRows = Object.entries(d.disk).map(([name,item]) => `<tr><td><strong>${esc(name)}</strong>${item.available === false ? '<small>Folder unavailable</small>' : ''}</td><td>${bytes(item.bytes)}</td><td>${number(item.files)}</td><td><meter min="0" max="${Math.max(1,storageTotal)}" value="${Number(item.bytes)}" aria-label="${esc(name)} share of application storage"></meter></td></tr>`).join('');
  const customers = (d.customers || []).filter(c => Number(c.attempts) > 0);
  $('#main').innerHTML = heading('Operations', 'Live service health and the controls that keep work moving.', '<a class="button" href="#admin/release">Launch checks</a><button id="refresh-ops">Refresh status</button>') +
    `<div class="desk-view rx-operations"><div class="rx-metrics">${stats}</div>
    ${s.queue_paused ? '<div class="rx-inline-tip"><strong>Processing is paused</strong><p>Uploaded jobs stay in the queue. Resume processing in the settings below.</p></div>' : ''}
    <section class="desk-panel"><div class="desk-section"><h2>Processing services</h2><small>Checked ${esc(niceDate(d.checked_at) || 'just now')}</small></div><div class="rx-services">${serviceCards}</div>
    ${missing.length ? `<div class="rx-inline-tip"><strong>${number(missing.length)} hosting requirements need attention</strong><p>${missing.map(c=>esc(c.label)).join(' · ')}</p><a href="#admin/release">Review launch checks ↗</a></div>` : ''}
    ${!engines.cleanup.online || !engines.branding.online ? '<p class="desk-meta rx-spacing">An offline engine cannot process its queued jobs. Check the worker on your hosting account; uploaded files remain in the queue.</p>' : ''}</section>
    <div class="rx-operations-grid"><section class="desk-panel"><div class="desk-section"><h2>Processing & retention</h2><span class="desk-meta">Administrator settings</span></div>
    <form id="operations-settings" class="stack"><details class="rx-settings-group" open><summary>Queue and render capacity</summary><div class="form-grid">${controls([['minimum_free_gb','Pause below free disk GB',0,10000],['worker_threads','Encoder threads',1,16],['job_retry_limit','Maximum job attempts',1,5],['job_retry_delay','Retry delay · seconds',5,3600]])}</div>${checkbox('Pause processing queue','queue_paused',s.queue_paused)}${checkbox('Run visual quality checks','quality_checks',s.quality_checks)}${checkbox('Allow one conservative quality retry','quality_retry',s.quality_retry)}</details>
    <details class="rx-settings-group"><summary>Files and backup retention</summary><div class="form-grid">${controls([['abandoned_upload_hours','Incomplete upload age · hours',1,8760],['unfinished_media_days','Unprocessed age · days (0 disables)',0,3650],['temporary_file_hours','Temporary file age · hours',1,8760],['backup_keep','Minimum backups to keep',1,1000],['backup_days','Backup age · days',1,3650]])}</div><p class="desk-meta">Active uploads and jobs are protected. Pinned backups are always kept.</p></details>
    <details class="rx-settings-group"><summary>Billing policy</summary>${checkbox('Revoke coverage after a confirmed full refund','refund_revoke_full',s.refund_revoke_full)}</details><button class="primary">Save operational settings</button></form></section>
    <section class="desk-panel"><div class="desk-section"><h2>Application storage</h2><span class="desk-pill">${bytes(storageTotal)}</span></div>${viewTable(['Folder','Size','Files','Share'],storageRows)}<p class="desk-meta rx-spacing">Last cleanup: ${esc(niceDate(d.last_cleanup?.at) || 'Not run yet')}</p><button id="cleanup-now">Run eligible cleanup</button></section></div>
    <section class="desk-panel"><div class="desk-section"><h2>Needs attention</h2><a href="#support/all">Customer support ↗</a></div><div class="rx-attention-summary"><a href="#support/all"><strong>${number(d.support_open)}</strong><span>Open support requests</span></a><div><strong>${number(d.email_failed)}</strong><span>Failed notification emails</span></div><div><strong>${number(d.recent_failures.length)}</strong><span>Recent failed cleanup jobs</span></div></div>
    ${d.email_failed ? '<button id="retry-emails">Retry failed notification emails</button>' : ''}
    ${d.recent_failures.length ? viewTable(['File / task','Customer','Attempts','Failure'],d.recent_failures.map(j=>`<tr><td>${esc(j.filename || j.type)}<small>${esc(niceDate(j.completed_at))}</small></td><td>${esc(j.name)}</td><td>${number(j.attempts)}</td><td class="rx-error-cell">${esc(j.error)}</td></tr>`).join('')) : '<p class="desk-meta rx-spacing">No failed cleanup jobs recorded.</p>'}</section>
    <section class="desk-panel"><div class="desk-section"><h2>Customer processing · 7 days</h2><span class="desk-meta">Both engines, including retries</span></div>${customers.length ? viewTable(['Customer','Attempts','Failures','Processing time'],customers.map(c=>`<tr><td>${esc(c.name)}</td><td>${number(c.attempts)}</td><td>${number(c.failed)}</td><td>${number(Math.round(c.processing_seconds || 0))}s</td></tr>`).join('')) : '<div class="rx-empty rx-empty-compact"><h3>Activity will appear after the first render</h3><p>Upload a small file and complete an export to validate processing on this host.</p><a class="button" href="#home">Open workspace</a></div>'}</section></div>`;
  on('#refresh-ops','click',() => act(renderOperations));
  on('#operations-settings','submit',event => {
    event.preventDefault();
    const settings = formValues(event.target);
    modal('Save operational settings',passwordConfirmation,'Save settings',async answer => { await api('admin.settings',{...answer,settings}); toast('Operational settings saved.'); await renderOperations(); });
  });
  on('#cleanup-now','click',() => modal('Apply storage cleanup','<p>Remove files and backups already eligible under your saved retention policies. Active uploads and processing jobs are protected.</p>' + passwordConfirmation,'Run cleanup',async answer => {
    const result = await api('admin.housekeeping',answer);
    toast('Cleanup finished: ' + Object.values(result.removed).reduce((sum,value)=>sum+Number(value),0) + ' inactive items removed.');
    await renderOperations();
  }));
  on('#retry-emails','click',() => modal('Retry failed notifications',passwordConfirmation,'Retry delivery',async answer => { await api('admin.email-retry',answer); toast('Failed emails returned to the delivery queue.'); await renderOperations(); }));
}
