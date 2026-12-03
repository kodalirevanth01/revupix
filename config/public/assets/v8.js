'use strict';
async function fileIdentity(file){
  // HTTP LAN uploads start fresh when the browser cannot hash verified resume data.
  if (!globalThis.crypto?.subtle) return '';
  const spans=[file.slice(0,1048576),file.slice(Math.max(0,Math.floor(file.size/2)-524288),Math.floor(file.size/2)+524288),file.slice(Math.max(0,file.size-1048576))];const data=await new Blob([file.name+'\n'+file.size+'\n'+file.lastModified+'\n',...spans]).arrayBuffer();return [...new Uint8Array(await crypto.subtle.digest('SHA-256',data))].map(b=>b.toString(16).padStart(2,'0')).join('');}
async function verifyUploadPrefix(file,pieces){let offset=0;for(const part of pieces||[]){const bytes=await file.slice(offset,offset+part.bytes).arrayBuffer();const digest=[...new Uint8Array(await crypto.subtle.digest('SHA-256',bytes))].map(b=>b.toString(16).padStart(2,'0')).join('');if(digest!==part.sha256)return false;offset+=part.bytes;}return true;}
async function resumeManifest(id,value){try{const db=await new Promise((resolve,reject)=>{const r=indexedDB.open('watermark-studio-uploads',1);r.onupgradeneeded=()=>r.result.createObjectStore('uploads');r.onsuccess=()=>resolve(r.result);r.onerror=()=>reject(r.error);});await new Promise((resolve,reject)=>{const t=db.transaction('uploads','readwrite');const key=location.pathname+':'+state.user.id+':'+id;value?t.objectStore('uploads').put({...value,user:state.user.id,at:Date.now()},key):t.objectStore('uploads').delete(key);t.oncomplete=resolve;t.onerror=()=>reject(t.error);});db.close();}catch{/* Server records remain available when browser storage is disabled. */}}
async function renderRecovery() {
  const d = await api('upload.pending');
  const rows = d.uploads.map(item => `<article class="desk-setting"><div><h3>${esc(item.name)}</h3><small>${bytes(item.expected_bytes)} · ${niceDate(item.created_at)}</small></div><a class="button" href="#batch/${Number(item.batch_id)}">Resume in batch</a></article>`).join('');
  $('#main').innerHTML = heading('Resume uploads', 'Select the same local files to continue where the last upload stopped.') + `<div class="desk-view">${viewPanel('Cleanup uploads', rows || '<p>All uploads are up to date.</p>')}<div class="desk-links"><a href="#brand/storage">Manage branding uploads</a></div></div>`;
}
async function renderWorkflows() {
  const d = await api('workflows');
  const active = d.workflows.find(workflow => Number(workflow.id) === Number(d.default));
  const cards = d.workflows.map(w => {
    const options = JSON.parse(w.definition);
    const isDefault = Number(d.default) === Number(w.id);
    const steps = ['Cleanup & video care', ...(options.captions ? ['Captions'] : []), ...(options.project_id ? ['Watermark'] : []), ...(options.formats || []).map(format => format === 'source' ? 'Original size' : format)];
    return `<article class="desk-workflow"><div><h3>${esc(w.name)}</h3><p>${steps.map(esc).join(' · ')}</p></div>
      <div class="actions"><button data-default-workflow="${isDefault ? 0 : Number(w.id)}">${isDefault ? 'Disable default' : 'Make default'}</button><button class="quiet danger" data-delete-workflow="${Number(w.id)}">Delete</button></div></article>`;
  }).join('');
  const runs = d.runs.map(run => `<article class="desk-setting"><div><h3>${esc(run.name)}</h3><small>${esc(run.status)}</small>${run.error ? `<p>${esc(run.error)}</p>` : ''}</div>
    <div class="actions">${['failed','cancelled'].includes(run.status) ? '<button class="primary" data-retry-workflow="'+Number(run.id)+'">Resume workflow</button>' : ''}${run.project_id ? `<a class="button" href="#brand/project/${Number(run.project_id)}">Open project</a>` : ''}${!['done','failed','cancelled'].includes(run.status) ? `<button data-cancel-workflow="${Number(run.id)}">Stop next steps</button>` : ''}</div></article>`).join('');
  $('#main').innerHTML = heading('Workflows', 'Save branding, captions and export settings for your next uploads.', '<button id="new-workflow" class="primary">Create workflow</button>') + `<div class="desk-view">
    <section class="desk-flow"><div><span>New video uploads</span><h2>${active ? esc(active.name) : 'Automatic cleanup'}</h2><p>${active ? 'Your default workflow runs after cleanup.' : 'Watermark detection and video repair run on every upload.'}</p></div>
      <ol aria-label="Processing order"><li>Upload</li><li>Clean & repair</li><li>${active ? 'Run workflow' : 'Download'}</li></ol></section>
    <div class="desk-columns">${viewPanel('Saved workflows', cards || '<p>Add a workflow to reuse watermark styles, generate captions or deliver multiple sizes automatically.</p>')}${viewPanel('Recent runs', runs || '<p>When a video uses a saved workflow, its progress and output will appear here.</p>')}</div>
    </div>`;
 on('#new-workflow','click',()=>modal('Create automatic workflow',field('Workflow name','name','','text','required maxlength="150"')+selectField('Reuse branding from a saved project','project_id',[[0,'No additional watermark'],...d.projects.map(p=>[p.id,p.name])],0)+selectField('Export sizes','format',[['source','Original size'],['social','Landscape, portrait and square']],'source')+checkbox('Generate captions with the installed local model','captions')+checkbox('Gentle background noise reduction','audio_denoise')+checkbox('Normalize audio loudness','audio_normalize',true)+checkbox('Use automatically for new video uploads','default',true)+'<p class="note">Existing project layers and visual settings are copied. Captions need speech and an installed local model. Review transcript accuracy before publishing.</p>','Save workflow',async x=>{await api('workflow.save',{...x,formats:x.format==='social'?['landscape','portrait','square']:['source']});await renderWorkflows();}));
 $$('[data-retry-workflow]').forEach(button=>button.onclick=()=>act(async()=>{await api('workflow.retry',{id:Number(button.dataset.retryWorkflow)});await renderWorkflows();}));
 $$('[data-default-workflow]').forEach(b=>b.onclick=()=>act(async()=>{await api('workflow.default',{id:Number(b.dataset.defaultWorkflow)});await renderWorkflows();}));$$('[data-delete-workflow]').forEach(b=>b.onclick=()=>act(async()=>{await api('workflow.delete',{id:Number(b.dataset.deleteWorkflow)});await renderWorkflows();}));$$('[data-cancel-workflow]').forEach(b=>b.onclick=()=>act(async()=>{await api('workflow.cancel',{id:Number(b.dataset.cancelWorkflow)});await renderWorkflows();}));
}
async function renderTimeline(){const d=await api('timeline');$('#main').innerHTML=heading('Project timeline','Uploads, cleanup, automatic workflows and branded exports in one activity view.')+field('Search activity','timeline-search','','search','id="timeline-search"')+`<section class="panel"><div class="panel-body" id="timeline-list"></div></section>`;const show=()=>{$('#timeline-list').innerHTML=d.events.filter(x=>(x.name+' '+x.event+' '+x.status).toLowerCase().includes($('#timeline-search').value.toLowerCase())).map(x=>`<div class="setting-row"><div><strong>${esc(x.name)}</strong><p>${esc(x.event)} · ${esc(x.status)} · ${niceDate(x.at)}</p></div><a class="button" href="${esc(x.href)}">Open</a></div>`).join('')||'<p>No matching activity.</p>';};on('#timeline-search','input',show);show();}
async function renderPrivacy() {
  const [privacy, ownership] = await Promise.all([api('account.requests'), api('ownership.state')]);
  const teams = [...ownership.organizations.map(o => ({...o, kind:'organization'})), ...ownership.creative_teams.map(t => ({...t, kind:'creative'}))];
  const transfers = ownership.transfers.map(t => {
    const incoming = Number(t.to_user) === Number(state.user.id);
    const text = incoming ? 'From ' + t.from_name : 'To ' + t.to_name;
    const controls = t.status === 'pending' ? `${incoming ? `<button data-accept-transfer="${Number(t.id)}">Accept ownership</button>` : ''}<button data-cancel-transfer="${Number(t.id)}">${incoming ? 'Decline' : 'Cancel'}</button>` : '';
    return `<div class="setting-row"><div><strong>${esc(t.kind)} · ${esc(text)}</strong><p>${esc(t.status)} · ${niceDate(t.expires_at)}</p></div><div>${controls}</div></div>`;
  }).join('');
  const ownershipPanel = viewPanel('Team ownership', `<p>Transfer ownership to an existing member. The person you choose has seven days to accept. For an organization, they take over billing management. The payment provider keeps the existing payment method.</p>
    ${teams.map(t=>`<div class="setting-row"><strong>${esc(t.name)}</strong><button data-offer-transfer="${t.kind}/${Number(t.id)}">Transfer ownership</button></div>`).join('')}${transfers || (!teams.length ? '<p>You have no pending transfers.</p>' : '')}`);
  $('#main').innerHTML = heading('Your data & account','Download your records and manage your account or team ownership.') + `<div class="desk-view">
    ${viewPanel('Export your records','<p>Download your profile, usage, media records, projects, invoices, support conversations and review comments as JSON.</p><button id="export-account">Download my data</button>')}
    ${ownershipPanel}
    ${viewPanel('Account deletion',`<p>An administrator checks active work, team ownership and billing. After approval, access closes and the worker erases local records and media.</p>
      <button id="delete-request" class="danger">Request account deletion</button>${privacy.requests.map(r=>`<div class="setting-row"><div><strong>${esc(r.status)}</strong><p>${esc(r.staff_note||r.reason)}</p><small>${niceDate(r.created_at)}</small></div></div>`).join('')}`)}
    <div id="privacy-admin"></div></div>`;
  on('#export-account','click',()=>modal('Confirm personal data export',passwordConfirmation,'Download',async data=>{
    const result=await api('account.export',data);
    const url=URL.createObjectURL(new Blob([JSON.stringify(result.export,null,2)],{type:'application/json'}));
    const link=document.createElement('a');link.href=url;link.download='watermark-studio-account.json';link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
  }));
  on('#delete-request','click',()=>modal('Request account deletion',field('Type DELETE','confirmation','','text','pattern="DELETE" required')+field('Reason','reason','Please delete my account and personal data.','text','maxlength="1000" required')+passwordConfirmation,'Submit request',async data=>{
    const result=await api('account.delete-request',data);toast(result.message);await renderPrivacy();
  }));
  $$('[data-offer-transfer]').forEach(button=>button.onclick=()=>{
    const [kind,id]=button.dataset.offerTransfer.split('/');
    modal('Offer ownership',field('Existing member email','email','','email','required')+passwordConfirmation,'Send transfer request',async data=>{await api('ownership.request',{...data,kind,id:Number(id)});await renderPrivacy();});
  });
  for(const [attribute,operation,label] of [['acceptTransfer','accept','Accept ownership'],['cancelTransfer','cancel','Cancel transfer']]){
    const selector=operation==='accept'?'[data-accept-transfer]':'[data-cancel-transfer]';
    $$(selector).forEach(button=>button.onclick=()=>modal(label,passwordConfirmation,label,async data=>{
      await api('ownership.'+operation,{...data,id:Number(button.dataset[attribute])});state=await api('bootstrap');await renderPrivacy();
    }));
  }
  if(state.user.role!=='admin')return;
  const [reviews,progress]=await Promise.all([api('admin.account-requests'),api('admin.erasure-jobs')]);
  const host=$('#privacy-admin');if(!host)return;
  const rows=reviews.requests.map(r=>{
    const open=['pending','reviewing','needs_action'].includes(r.status);
    const job=progress.jobs.find(j=>Number(j.request_id)===Number(r.id));
    return `<div class="setting-row"><div><strong>${esc(r.name||'Erased account')} ${esc(r.email||'')}</strong><p>${esc(r.status)} · ${esc(r.staff_note||r.reason)}</p>${job?.error ? `<p class="note">${esc(job.error)}</p>` : ''}</div>
    <div>${open?`<button data-review-request="${Number(r.id)}">Review</button><button class="danger" data-erase-request="${Number(r.id)}">Check &amp; erase</button>`:''}</div></div>`;
  }).join('');
  host.innerHTML=viewPanel('Customer deletion requests',rows||'<p>No deletion requests.</p>','<button id="refresh-erasure">Refresh</button>');
  on('#refresh-erasure','click',()=>act(renderPrivacy));
  $$('[data-review-request]').forEach(b=>b.onclick=()=>modal('Update deletion request',selectField('Status','status',[['reviewing','Reviewing'],['needs_action','Customer action needed'],['cancelled','Cancelled at customer request']],'reviewing')+field('Customer-visible update','note','','text','required maxlength="1000"')+passwordConfirmation,'Update request',async data=>{await api('admin.account-request',{...data,id:Number(b.dataset.reviewRequest)});await renderPrivacy();}));
  $$('[data-erase-request]').forEach(b=>b.onclick=()=>act(async()=>{
    const id=Number(b.dataset.eraseRequest);
    const check=await api('admin.erasure-preflight',undefined,'&id='+id);
    if(check.blockers.some(issue=>/subscription|checkout|billing change/i.test(issue))){modal('Check billing before erasure','<ul>'+check.blockers.map(s=>'<li>'+esc(s)+'</li>').join('')+'</ul><p>Refresh the stored status from the payment provider after the customer cancels or a checkout expires.</p>'+passwordConfirmation,'Refresh billing status',async data=>{await api('admin.erasure-refresh-billing',{...data,id});toast('Provider status checked. Run the erasure check again.');await renderPrivacy();});return;}
    if(check.blockers.length){modal('Resolve these items before erasure','<ul>'+check.blockers.map(s=>'<li>'+esc(s)+'</li>').join('')+'</ul>','Close',async()=>{});return;}
    modal('Permanently erase this account','<p>This removes the customer’s account, private media and local records. Keep existing archives under your backup policy. Make a new backup after erasure so it can be restored safely.</p>'+checkbox('I reviewed backup retention and external copies.','backup_ack')+field('Type ERASE','confirmation','','text','pattern="ERASE" required')+passwordConfirmation,'Erase account',async data=>{await api('admin.erasure',{...data,id});toast('Account erasure queued.');await renderPrivacy();});
  }));
}

async function renderRetentionStatus() {
  const host = $('#retention-status');
  if (!host) return;
  const s = await api('retention.state');
  if (!host.isConnected) return;
  const atLimit = s.warning && s.next && !s.grace_active;
  host.innerHTML = `<strong>${number(s.saved)} saved video${s.saved === 1 ? '' : 's'}${s.unlimited ? ' · No video-count expiry' : ' / ' + number(s.keep)}</strong>${atLimit ? `<p>Next for removal: <strong>${esc(s.next.name)}</strong>. Download it before new videos finish. Its uploaded source and related exports will also be removed.</p>` : ''}`;
  if (s.grace_active && s.grace_until) {
    const notice = document.createElement('p');
    notice.textContent = 'Your saved videos are protected until ' + niceDate(s.grace_until) + '. Download files you want to keep before the free retention policy resumes.';
    host.append(notice);
  }
  if (s.unlimited && s.days) {
    const age = document.createElement('p');
    age.textContent = 'Files expire after ' + number(s.days) + ' days under the free storage policy.';
    host.append(age);
  }
  const disclosure = host.closest('#library-retention');
  if (disclosure && (atLimit || s.grace_active)) {
    disclosure.open = true;
    disclosure.classList.add('desk-at-limit');
    disclosure.querySelector('summary').textContent = 'Download older videos before new results arrive';
  }
}
