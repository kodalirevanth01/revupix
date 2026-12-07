'use strict';
function viewPanel(title, content, action = '') {
  return `<section class="desk-panel"><header class="desk-section"><h2>${esc(title)}</h2>${action}</header>${content}</section>`;
}

function viewTable(headers, rows) {
  return `<div class="desk-table"><table><thead><tr>${headers.map(label => `<th scope="col">${esc(label)}</th>`).join('')}</tr></thead><tbody>${rows}</tbody></table></div>`;
}

function resultLibraryCard(file) {
  const id = Number(file.id);
  return `<article class="result-card desk-result">${resultPreviewButton(file)}
    <div class="result-body"><h3 title="${esc(file.name)}">${esc(file.name)}</h3>
    <p class="desk-meta">${file.kind === 'video' ? 'Video' : 'Image'} · ${bytes(file.output_bytes)}${file.completed_at ? ` · ${esc(niceDate(file.completed_at).split(',')[0])}` : ''}</p>
    <div class="desk-card-actions"><a class="button primary" href="file.php?id=${id}&amp;type=output&amp;download=1" aria-label="Download ${esc(file.name)}">Download</a>
<details class="desk-more" name="library-actions">
<summary aria-label="More actions for ${esc(file.name)}">More</summary>
      <div><a href="#batch/${Number(file.batch_id)}/compare/${id}">Compare with original</a>
      <button data-brand-result="${id}">Add your watermark</button>
      <button data-report="${id}">Report a problem</button>
      <button class="danger" data-delete-media="${id}">Delete file</button></div>
    </details></div></div></article>`;
}

async function renderDownloads() {
  state = await api('bootstrap');
  const data = await api('storage');
  const available = data.files.filter(file => file.status === 'done' && !file.expired_at);
  const batchIds = [...new Set(available.map(file => Number(file.batch_id)))];
  const batchNames = new Map((state.batches || []).map(row => [Number(row.id), row.name]));
  const zipActions = batchIds.length ? `<div class="library-zip">
    ${batchIds.length > 1 ? `<label><span>Batch</span><select id="library-zip-batch">${batchIds.map(id => `<option value="${id}">${esc(batchNames.get(id) || 'Batch ' + id)}</option>`).join('')}</select></label>` : ''}
    <a class="button" id="library-zip-download" href="download.php?batch=${batchIds[0]}">Download batch ZIP</a></div>` : '';
  const history = data.files.map(file => `<tr><td>${esc(file.name)}</td><td>${esc(file.status)}</td><td>${bytes(Number(file.source_bytes) + Number(file.output_bytes))}</td><td><a href="#batch/${Number(file.batch_id)}">Open batch</a></td></tr>`).join('');
  $('#main').innerHTML = heading('Results & downloads', 'Play your finished media, compare edits and download files.') + `
    <div class="desk-view">
    <nav class="desk-tabs" aria-label="Results"><a href="#downloads" aria-current="page">Cleaned media</a><a href="#brand/exports">Branded exports</a><a href="#brand/premium/downloads">Branded ZIPs</a></nav>
    <div class="desk-library-head"><div><h2>Your media <span class="desk-count">${number(available.length)}</span></h2><p class="desk-meta">${bytes(state.storage_bytes || 0)} of ${bytes(state.account.storage_limit || 0)} used</p></div>${zipActions}</div>
<details id="library-retention" class="desk-disclosure"><summary>Storage & retention</summary>${retentionNotice()}</details>
    ${available.length ? `<div class="result-grid desk-results">${available.map(resultLibraryCard).join('')}</div>` : `<div class="desk-empty"><h3>Your first result starts with an upload</h3><p>Finished images and videos will be ready to preview here.</p><a class="button primary" href="#home">Upload media</a></div>`}
    ${history ? `<details class="desk-disclosure"><summary>File history <span>${number(data.files.length)}</span></summary>${viewTable(['File', 'Status', 'Storage', 'Batch'], history)}</details>` : ''}
    </div>`;
  on('#library-zip-batch', 'change', event => {
    $('#library-zip-download').href = 'download.php?batch=' + Number(event.currentTarget.value);
  });
bindResultPreviews(available);
  $$('.desk-more').forEach(menu => {
    menu.addEventListener('keydown', event => {
      if (event.key === 'Escape' && menu.open) {
        menu.open = false;
        menu.querySelector('summary').focus();
      }
    });
    menu.addEventListener('focusout', event => {
      if (event.relatedTarget && !menu.contains(event.relatedTarget)) menu.open = false;
    });
  });
  bindSupportButtons();
  void renderRetentionStatus().catch(() => {});
  $$('[data-delete-media]').forEach(button => button.onclick = () => modal('Delete this file?', '<p>The uploaded source and cleaned result will be removed from the app.</p>', 'Delete file', async () => {
    await legacy('media.delete', {id:Number(button.dataset.deleteMedia)});
    await renderDownloads();
  }));
}
async function renderPresets(){const data=await api('presets');state.presets=data.presets;$('#main').innerHTML=heading('Saved presets','Reuse a watermark position and output settings across batches.')+`<div class="batch-grid">${data.presets.map(p=>{const a=JSON.parse(p.areas_json),o=JSON.parse(p.options_json);return `<article class="batch-card"><span class="folder">▧</span><h3>${esc(p.name)}</h3><p class="note">${a.length} removal area${a.length===1?'':'s'} · ${esc(o.mode)} cleanup · ${esc(o.quality)} quality</p><p class="note">Load this preset in any file’s review editor.</p><button data-remove-preset="${p.id}" class="quiet danger">Delete preset</button></article>`;}).join('')}</div>${!data.presets.length?'<div class="empty"><h3>Save your first preset in the editor</h3><p>Adjust a watermark area, then choose Save as preset.</p><a href="#home" class="button primary">Open studio</a></div>':''}`;$$('[data-remove-preset]').forEach(b=>b.onclick=()=>modal('Delete preset?','<p>Files already using these settings will keep them.</p>','Delete',async()=>{await api('preset.delete',{id:Number(b.dataset.removePreset)});await renderPresets();}));}
async function renderTeam() {
  const data = await api('organization');
  const org = data.organization;
  const owner = org && Number(org.owner_id) === Number(state.user.id);
  let team;
  if (org) {
    const members = data.members.map(user => {
      const isOwner = Number(user.id) === Number(org.owner_id);
      return `<tr><td><strong>${esc(user.name)}</strong><small>${esc(user.email)}</small></td><td>${isOwner ? 'Owner' : 'Member'}${user.active ? '' : ' · Disabled'}</td><td>${owner && !isOwner ? `<button class="quiet danger" data-member="${Number(user.id)}">Remove</button>` : ''}</td></tr>`;
    }).join('');
    const invitations = owner && data.invitations.length ? `<details class="desk-disclosure"><summary>Invitation history</summary>${data.invitations.map(item => `<p>${esc(item.email)} · ${item.used_at ? 'Accepted' : 'Expires ' + niceDate(item.expires_at)}</p>`).join('')}</details>` : '';
    team = viewPanel(org.name, `<p>${number(data.members.length)} of ${number(org.seat_limit)} seats in use</p>${viewTable(['Member', 'Role', ''], members)}${invitations}<div class="desk-links">${owner ? '<a href="#billing">Manage team plan</a><a href="#privacy">Transfer ownership</a>' : '<button id="leave-team" class="quiet danger">Leave organization</button>'}</div>`, owner ? '<button class="primary" id="invite-member">Invite member</button>' : '');
  } else {
    team = `<section class="desk-panel"><div class="desk-section"><h2>Create an organization</h2></div><p>Give your team a name to start inviting members. A team plan provides a shared video allowance.</p>
    <form id="create-team" class="desk-team-form">${field('Organization name','name','','text','maxlength="150" required autocomplete="organization" placeholder="Studio or company name"')}<button class="primary">Create organization</button></form></section>`;
  }
  $('#main').innerHTML = heading('Your team', 'Manage membership and choose which projects to share.') + `<div class="desk-view desk-columns">${team}
    <aside class="desk-panel desk-side"><h2>Project sharing</h2><p>Members have private workspaces. Choose what collaborators can review or reuse.</p>
    <nav class="desk-link-list" aria-label="Collaboration"><a href="#brand/premium/teams">Shared templates</a><a href="#brand/reviews">Private reviews</a><a href="#brand/premium/clients">Client review links</a></nav></aside></div>`;
  on('#create-team','submit',e=>{e.preventDefault();act(async()=>{await api('organization.create',formValues(e.target));state=await api('bootstrap');await renderTeam();});});
  on('#invite-member','click',()=>modal('Invite a teammate',field('Their account email','email','','email','required')+checkbox('Send this invitation by email (requires configured email delivery)','send_email',false),'Create invitation',async d=>{const r=await api('organization.invite',d);setTimeout(()=>modal('Invitation ready',`<p>Share this private link with the invited person. They must sign in with the matching email address.</p>${r.email_error?`<p class="form-error">${esc(r.email_error)}</p>`:r.email_sent?'<p>Email accepted by the SMTP server.</p>':''}${field('Invitation link','url',r.url,'text','readonly')}`,'Copy link',async()=>{await navigator.clipboard.writeText(r.url);toast('Invitation copied.');}),0);await renderTeam();}));
  $$('[data-member]').forEach(b=>b.onclick=()=>modal('Remove this member?','<p>Their personal files stay in their account. They will lose organization plan access.</p>','Remove member',async()=>{await api('organization.remove',{id:Number(b.dataset.member)});await renderTeam();}));
  on('#leave-team','click',()=>modal('Leave organization?','<p>Your account will return to its individual allowance.</p>','Leave',async()=>{await api('organization.leave',{});await renderTeam();}));
}
function billingPlanCard(plan, account, providers, billing) {
  const isTeam = plan.kind === 'organization';
  const priced = Number(plan.price_minor) > 0;
  const selfServe = priced && providers.length;
  const org = account.organization;
  let action;
  if (Number(account.plan?.id) === Number(plan.id)) {
    action = '<span class="desk-pill">Current plan</span>';
  } else if (org && (!isTeam || Number(org.owner_id) !== Number(state.user.id))) {
    action = '<a href="#team">View your organization</a>';
  } else if (isTeam && !org && selfServe) {
    action = '<a class="button" href="#team">Create organization</a>';
  } else if (selfServe && billing?.subscriptions?.some(sub=>!sub.cancel_at_end && ['active','authenticated','trialing'].includes(sub.status) && sub.period_end)) {
    const active = billing.subscriptions.find(sub=>!sub.cancel_at_end && ['active','authenticated','trialing'].includes(sub.status) && sub.period_end);
    const current = billing.plans.find(p=>Number(p.id)===Number(active.plan_id));
    const pending = billing.changes.some(c=>Number(c.subscription_id)===Number(active.id));
    action = current?.kind===plan.kind && current?.currency===plan.currency && !pending ? '<button data-change-sub="' + Number(active.id) + '" data-target-plan="' + Number(plan.id) + '">Change to '+esc(plan.name)+'</button>' : '<span class="desk-pill">See subscriptions below</span>';
  } else if (selfServe) {
    action = `<button class="primary" data-plan="${Number(plan.id)}">Choose ${esc(plan.name)}</button>`;
  } else {
    action = `<button data-ask-plan="${Number(plan.id)}">Ask about ${esc(plan.name)}</button>`;
  }
  return `<article class="desk-plan"><header><div><span>${isTeam ? 'Organization' : 'Individual'}</span><h3>${esc(plan.name)}</h3></div>${priced ? `<p><strong>${esc(money(plan.price_minor, plan.currency))}</strong><small> / month${plan.per_seat ? ' / seat' : ''}</small></p>` : ''}</header>
    <ul><li><strong>${number(plan.monthly_videos)}</strong> videos${plan.per_seat ? ' per seat' : ''} each billing period</li>
    <li>${isTeam ? `Up to ${number(plan.max_seats)} team members` : 'Personal studio access'}</li><li>Keep finished videos up to your storage capacity</li></ul><footer>${action}</footer></article>`;
}

function subscriptionChangeControls(subscription, data) {
  const id = Number(subscription.id);
  const pending = (data.changes || []).find(change => Number(change.subscription_id) === id);
  if (pending) {
    const replacement = ['awaiting_end', 'replacement_checkout'].includes(pending.status);
    const due = Number.isFinite(Date.parse(pending.effective_at + 'Z')) && Date.parse(pending.effective_at + 'Z') <= Date.now();
    const date = pending.effective_at ? ' · ' + niceDate(pending.effective_at) : '';
    let buttons = '';
    if (replacement && due) buttons += '<button data-replace-sub="' + id + '">Authorize new mandate</button>';
    if (pending.status === 'requesting') buttons += '<button data-change-sub="' + id + '">Continue request</button>';
    if (pending.status !== 'replacement_checkout') buttons += '<button class="quiet" data-withdraw-sub="' + id + '">Withdraw request</button>';
    return '<small>' + esc(pending.plan_name) + ' · ' + number(pending.seats) + ' seat(s)' + esc(date) + '</small><p>' +
      esc(replacement ? 'Your current renewal ends first. Return here to authorize the replacement.' : (pending.status === 'scheduled' ? 'Scheduled for renewal' : 'Change requested')) +
      '</p>' + (pending.error ? '<p>' + esc(pending.error) + '</p>' : '') + buttons;
  }
  const current = data.plans.find(plan => Number(plan.id) === Number(subscription.plan_id)) || {id:subscription.plan_id,kind:subscription.plan_kind,currency:subscription.plan_currency};
  const candidates = current ? data.plans.filter(plan => plan.kind === current.kind && plan.currency === current.currency && Number(plan.price_minor)>0) : [];
  const canChange = candidates.length && (current.kind === 'organization' || candidates.some(plan => Number(plan.id)!==Number(current.id))) &&
    ['active','authenticated','trialing'].includes(subscription.status) && !subscription.cancel_at_end && !subscription.payment_problem && subscription.period_end;
  return canChange ? '<button data-change-sub="' + id + '">Change plan or seats</button>' : '';
}
function bindSubscriptionChanges(data) {
  $$('[data-change-sub]').forEach(button=>button.onclick=()=>{
    const id=Number(button.dataset.changeSub);
    const sub=data.subscriptions.find(row=>Number(row.id)===id);
    const current=data.plans.find(plan=>Number(plan.id)===Number(sub.plan_id)) || {id:sub.plan_id,kind:sub.plan_kind,currency:sub.plan_currency};
    if(!current)return;
    const pending=(data.changes||[]).find(change=>Number(change.subscription_id)===id);
    const plans=data.plans.filter(plan=>plan.kind===current.kind && plan.currency===current.currency && Number(plan.price_minor)>0);
    const choices=plans.map(plan=>[plan.id, plan.name+' · '+money(plan.price_minor,plan.currency)+(plan.per_seat?' / seat / month':' / month')]);
    const replacement=sub.provider==='razorpay';
    const terms=replacement ? 'Eligible card subscriptions can change at renewal. For UPI, eMandate or a restricted card, select the replacement option below. Your old renewal will stop and you must return after the paid period ends to authorize the new mandate. Withdrawing a replacement request leaves the old renewal stopped.' :
      'The new price and seat count apply at your next paid renewal. Your current period continues at its existing price.';
    const target=pending?.plan_id||button.dataset.targetPlan||current.id;
    const seats=current.kind==='organization' ? field('Seats','seats',pending?.seats||sub.seats,'number','min="1" required') : '';
    modal('Change plan or seats',selectField('Monthly plan','plan_id',choices,target)+seats+'<p id="change-total" aria-live="polite"></p><p>'+esc(terms)+'</p>'+
      (replacement ? checkbox('End the old renewal and authorize a replacement after it expires','replace_mandate') : '')+passwordConfirmation,
      'Confirm change',async details=>{
        const plan=plans.find(item=>Number(item.id)===Number(details.plan_id));
        await api('subscription.change',{...details,id,expected_price:plan.price_minor,expected_currency:plan.currency});await renderBilling();
      });
    const form=$('#dialog-form');
    const total=()=>{
      const chosen=plans.find(plan=>Number(plan.id)===Number(form.elements.plan_id.value));
      if(form.elements.seats)form.elements.seats.max=String(chosen.max_seats);
      $('#change-total').textContent='Requested monthly price: '+money(chosen.price_minor*(chosen.per_seat?Number(form.elements.seats?.value||1):1),chosen.currency);
    };
    form.elements.plan_id.onchange=total;
    if(form.elements.seats)form.elements.seats.oninput=total;
    total();
  });
  $$('[data-withdraw-sub]').forEach(button=>button.onclick=()=>modal('Withdraw plan change?', '<p>A Razorpay mandate already set to end will still stop at the end of the paid period.</p>'+passwordConfirmation,
    'Withdraw request',async details=>{await api('subscription.change-cancel',{...details,id:Number(button.dataset.withdrawSub)});await renderBilling();}));
  $$('[data-replace-sub]').forEach(button=>button.onclick=()=>modal('Authorize replacement mandate', '<p>Review the payment terms in Razorpay checkout.</p>'+passwordConfirmation,
    'Open Razorpay checkout', async details=>{const result=await api('subscription.replace',{...details,id:Number(button.dataset.replaceSub)});location.assign(result.url);}));
}
async function renderBilling() {
  const data = await api('billing');
  const a = data.account;
  state.account = a;
  const providers = Object.entries(data.providers).filter(([, enabled]) => enabled);
  const detail = a.complimentary ? 'Complimentary access' + (a.until ? ' until ' + niceDate(a.until) : '') : a.paid && a.until ? 'Paid through ' + niceDate(a.until) : a.admin_exempt ? 'Administrator access' : a.limit === null ? 'Unlimited daily processing' : 'Daily allowance';
  const subscriptionRows = data.subscriptions.map(s => `<tr><td>${esc(s.provider)}</td><td>${esc(s.status)}${s.payment_problem ? ' · Payment needs attention' : ''}${s.cancel_at_end ? ' · Ends after this period' : ''}</td><td>${number(s.seats)}</td><td>${niceDate(s.period_end) || 'Awaiting payment'}</td><td>${subscriptionChangeControls(s,data)}${['active','trialing','authenticated','pending','created','past_due','unpaid','halted'].includes(s.status) && !s.cancel_at_end ? `<button data-cancel-sub="${Number(s.id)}" class="quiet danger">Cancel renewal</button>` : ''}</td></tr>`).join('');
  $('#main').innerHTML = heading('Plans & usage', 'Your video allowance, membership and payment history.') + `<div class="desk-view">
    <section class="desk-membership" aria-label="Current membership"><div class="desk-membership-name"><span>Current plan</span><h2>${esc(a.name)}</h2><p>${esc(detail)}</p></div>
<dl><div><dt>Videos remaining</dt><dd>${a.remaining === null ? 'Unlimited' : number(a.remaining)}<small>${number(a.used)} completed · ${number(a.reserved)} reserved</small></dd></div>
    <div><dt>Saved video limit</dt><dd>${state.retained_videos === null ? 'Unlimited' : number(state.retained_videos)}<small>${state.retained_videos === null ? 'Storage capacity applies' : 'Oldest upload expires first'}</small></dd></div></dl></section>
    <details class="desk-disclosure"><summary>How your allowance works</summary><p>Free videos renew at midnight in India. Paid allowances follow the billing period. A successful video counts once. Images, short previews and reprocessing use no additional video credits. Shared IP limits may affect the free allowance.</p></details>
    ${data.plans.length ? `<section><header class="desk-section"><h2>Available plans</h2></header><div class="desk-plan-grid">${data.plans.map(plan => billingPlanCard(plan, a, providers,data)).join('')}</div></section>` : ''}
    ${viewPanel('Subscriptions', subscriptionRows ? viewTable(['Provider', 'Status', 'Seats', 'Paid through', ''], subscriptionRows) : '<p class="desk-meta">You have no subscriptions yet.</p>')}
    <div id="billing-invoices"></div></div>`;
  $$('[data-ask-plan]').forEach(button => button.onclick = () => {
    const plan = data.plans.find(row => Number(row.id) === Number(button.dataset.askPlan));
    reportProblem(0, {category:'billing', subject:'Plan enquiry · ' + plan.name});
  });
$$('[data-plan]').forEach(button => button.onclick = () => {
    const plan = data.plans.find(row => Number(row.id) === Number(button.dataset.plan));
    const seats = plan.kind === 'organization' ? field('Seats','seats',a.organization?.seat_limit || 1,'number',`min="1" max="${Number(plan.max_seats)}" required`) : '';
    const gateways = providers.map(([key]) => [key,key === 'stripe' ? 'Stripe' : 'Razorpay']);
    modal('Subscribe to ' + plan.name, `<p>${esc(money(plan.price_minor,plan.currency))} per month${plan.per_seat ? ' per seat' : ''}. Confirm payment on the provider’s checkout page.</p>${selectField('Payment gateway','provider',gateways,gateways[0][0])}${seats}`, 'Continue to checkout', async details => {
      const result = await api('checkout', {...details, plan_id:plan.id});
      location.assign(result.url);
    });
  });
  bindSubscriptionChanges(data);
  await appendInvoices();
  $$('[data-cancel-sub]').forEach(b=>b.onclick=()=>modal('Cancel monthly renewal?',`<p>Your paid access continues until the end of the paid period.</p>${passwordConfirmation}`,'Cancel renewal',async d=>{await api('subscription.cancel',{...d,id:Number(b.dataset.cancelSub)});await renderBilling();}));
}
async function renderAccount() {
  state = await api('bootstrap');
  const [devices, watch] = await Promise.all([api('devices'), api('watch')]);
  const user = state.user;
  const deviceRows = devices.devices.map(d => `<tr><td>${esc(d.name)}</td><td>${niceDate(d.last_used_at) || 'Unused'}</td><td>${niceDate(d.expires_at)}</td><td><button class="quiet danger" data-revoke="${Number(d.id)}">Revoke</button></td></tr>`).join('');
  const folders = watch.folders.map(f => `<div class="desk-setting"><div><h3>${esc(f.name)}</h3><small>${esc(f.path)}</small><p>${f.active ? 'Enabled' : 'Paused'} · ${f.auto_queue ? 'Automatic cleanup' : 'Import for review'}</p><small>${esc(f.error || (f.last_scan ? 'Last scanned ' + niceDate(f.last_scan) : 'Awaiting first scan'))}</small></div><div class="actions"><button data-watch="${Number(f.id)}">${f.active ? 'Pause' : 'Resume'}</button><button class="quiet danger" data-watch-delete="${Number(f.id)}">Disconnect</button></div></div>`).join('');
  $('#main').innerHTML = heading('Account', 'Manage your profile, security and connected tools.') + `<div class="desk-view">
    <section class="desk-profile"><div class="desk-initial" aria-hidden="true">${esc(user.name.trim().charAt(0).toUpperCase())}</div><div><h2>${esc(user.name)}</h2><p>${esc(user.email)}</p><span class="desk-pill">${state.account.email_verified ? 'Email verified' : 'Email unverified'}</span></div>
    <div class="actions">${!state.account.email_verified ? '<button id="verify-email">Send verification link</button>' : ''}<button id="change-password">Change password</button></div></section>
    <div class="desk-account-grid"><div id="account-security"></div><div id="account-preferences"></div></div>
    ${viewPanel('Chrome extension', `<p>Pair your browser to upload and process files. A device key expires after 90 days.</p><div class="desk-links"><a href="extension.php" target="_blank" rel="noopener">Installation guide</a></div>${deviceRows ? viewTable(['Device', 'Last used', 'Expires', ''], deviceRows) : '<p class="desk-meta desk-divider">No devices connected.</p>'}`, '<button id="new-device">Create extension key</button>')}
    <div class="desk-account-grid">${viewPanel('Folder imports', folders || '<p>Ask your administrator to connect a folder on the processing server for automatic imports.</p>')}${viewPanel('Account data', '<p>Download your account records or request account deletion.</p><div class="desk-links"><a href="#privacy">Manage your data</a></div>')}</div>
    </div>`;
  await appendAccountSecurity();on('#verify-email','click',()=>act(async()=>{await api('verification.send',{});toast('Verification link sent.');}));
  on('#change-password','click',()=>modal('Change your password',passwordConfirmation+field('New password','password','','password','minlength="12" maxlength="72" required'),'Save password',async d=>{await api('account.password',d);await init();toast('Password changed. Please sign in again.');}));
  on('#new-device','click',()=>modal('Connect the Chrome extension',field('Device name','name','Chrome on my computer','text','maxlength="100" required')+passwordConfirmation,'Create key',async d=>{const r=await api('device.create',d);await renderAccount();setTimeout(()=>modal('Copy your extension key',`<p>This key is shown only once. Keep it private.</p>${field('Server URL','server',r.url,'text','readonly')}${field('Extension key','token',r.token,'text','readonly')}`,'Copy key',async()=>{await navigator.clipboard.writeText(r.token);toast('Key copied.');}),0);}));
  $$('[data-revoke]').forEach(b=>b.onclick=()=>act(async()=>{await api('device.revoke',{id:Number(b.dataset.revoke)});await renderAccount();}));
  $$('[data-watch]').forEach(b=>b.onclick=()=>act(async()=>{await api('watch.toggle',{id:Number(b.dataset.watch)});await renderAccount();}));
  $$('[data-watch-delete]').forEach(b=>b.onclick=()=>modal('Disconnect this folder?','<p>Already imported files stay in your account.</p>','Disconnect',async()=>{await api('watch.delete',{id:Number(b.dataset.watchDelete)});await renderAccount();}));
}
