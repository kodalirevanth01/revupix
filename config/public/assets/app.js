'use strict';
const $ = (selector, root = document) => root.querySelector(selector);
const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
const bytes = value => value >= 1073741824 ? (value/1073741824).toFixed(1)+' GB' : value >= 1048576 ? (value/1048576).toFixed(1)+' MB' : Math.round(value/1024)+' KB';
let state, batch, files = [], selected = null, area, dirty = false, uploading = false, view = 'batches', resultMode = false, pollBusy = false, toastTimer;
async function api(action, data, query = '') {
  const response = await fetch('api.php?action='+encodeURIComponent(action)+query, data === undefined ? {} : {method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':state?.csrf || ''},body:JSON.stringify(data)});
  let value; try { value = await response.json(); } catch { throw new Error('The server did not return a valid response. Check that Apache and MySQL are running.'); }
  if (!response.ok) throw new Error(value.error || 'Request failed.');
  if (value.csrf && state) state.csrf = value.csrf;
  return value;
}
function toast(message, error = false) { const el=$('#toast'); el.textContent=message;el.className='show'+(error?' error':'');clearTimeout(toastTimer);toastTimer=setTimeout(()=>el.className='',6500); }
async function action(fn) {try {await fn();} catch(error){toast(error.message,true);} }
function bind(selector, event, callback) { const el=$(selector);if(el)el.addEventListener(event,callback); }
function workerHTML(online) {return `<span class="worker ${online?'online':''}">${online?'● Worker ready':'Worker offline'}</span>`;}
async function init() {
  try {state = await api('state'); if (!state.user) return renderAuth();renderShell();await route();}
  catch(error){$('#app').innerHTML=`<div class="loading"><h2>Cannot connect yet</h2><p>${esc(error.message)}</p><p>Start Apache and MySQL in Laragon, then refresh.</p><button id="reload">Try again</button></div>`;bind('#reload','click',init);}
}
function renderAuth() {
  const setup=state.setup;
  $('#app').innerHTML=`<div class="auth-layout"><section class="auth-brand"><div class="brand"><img src="assets/icon.svg" alt="">Watermark Remover</div><div class="auth-message"><h1>A clean finish.<br>For every frame.</h1><p>Remove a fixed visible watermark from your images and videos, all in one batch.</p><div class="auth-features"><span>✓ &nbsp; Upload once. Process together.</span><span>✓ &nbsp; Separate, private user accounts.</span><span>✓ &nbsp; Originals stay safely on your computer.</span></div></div><footer>LOCAL MEDIA WORKSPACE · POWERED BY LARAGON</footer></section><section class="auth-form-wrap"><div class="auth-form"><div class="eyebrow">${setup?'Let’s get started':'Your local workspace'}</div><h2>${setup?'Create your administrator':'Welcome back'}</h2><p>${setup?'Set up the first account. You can add more logins from the Users screen.':'Sign in to your private batches and downloads.'}</p><form id="auth-form">${setup?'<label>Your name<input name="name" autocomplete="name" maxlength="100" required></label>':''}<label>Email address<input type="email" name="email" autocomplete="username" maxlength="190" required></label><label>Password<input type="password" name="password" autocomplete="${setup?'new-password':'current-password'}" ${setup?'minlength="12"':''} maxlength="72" required></label>${setup?'<span class="note">Use at least 12 characters.</span>':''}<div id="auth-error" class="form-error" role="alert"></div><button class="primary" type="submit">${setup?'Create administrator':'Sign in'}</button></form><p class="note">${setup?'Setup is available only on this computer.':'Need an account? Your administrator can create one.'}</p></div></section></div>`;
  bind('#auth-form','submit',async event=>{event.preventDefault();const button=$('button',event.target);button.disabled=true;$('#auth-error').textContent='';try{await api(setup?'setup':'login',Object.fromEntries(new FormData(event.target)));await init();}catch(error){$('#auth-error').textContent=error.message;button.disabled=false;}});
}
function renderShell() {
  $('#app').innerHTML=`<div class="shell"><aside class="sidebar"><div class="brand"><img src="assets/icon.svg" alt="">Watermark Remover</div><nav><button class="nav-item quiet" data-nav="batches"><span class="nav-icon">▦</span>My batches</button>${state.user.role==='admin'?'<button class="nav-item quiet" data-nav="users"><span class="nav-icon">♙</span>Users</button>':''}<button class="nav-item quiet" data-nav="settings"><span class="nav-icon">⚙</span>Settings & help</button></nav><div class="sidebar-bottom"><div class="local-note"><strong>Your media stays local</strong>Processing runs on this computer. Original files are preserved.</div><div class="row"><div class="avatar">${esc(state.user.name[0].toUpperCase())}</div><div class="user-text"><strong>${esc(state.user.name)}</strong><span>${esc(state.user.role)}</span></div></div></div></aside><section class="content"><header class="topbar"><span class="topbar-title">Workspace / <span id="page-label">My batches</span></span><div class="row"><div id="worker-state">${workerHTML(state.worker)}</div><button id="signout" class="quiet small">Sign out</button></div></header><main id="main"></main></section></div>`;
  document.querySelectorAll('[data-nav]').forEach(el=>el.addEventListener('click',()=>{if(uploading)return toast('Wait for the uploads to finish.',true);location.hash=el.dataset.nav;}));
  bind('#signout','click',()=>action(async()=>{if(uploading)throw new Error('Wait for the uploads to finish.');await api('logout',{});location.hash='';await init();}));
}
async function route() {
  if(!state?.user)return;
  const hash=location.hash.slice(1)||'batches';
  if((uploading||dirty)&&batch&&hash!=='batch/'+batch.id){history.replaceState(null,'','#batch/'+batch.id);toast(uploading?'Wait for the uploads to finish.':'Save the area before leaving this batch.',true);return;}
  view=hash.startsWith('batch/')?'batch':hash;
  document.querySelectorAll('[data-nav]').forEach(el=>el.classList.toggle('active',el.dataset.nav===(view==='batch'?'batches':view)));
  $('#page-label').textContent=view==='users'?'Users':view==='settings'?'Settings & help':'My batches';
  if(view==='batch')return loadBatch(Number(hash.split('/')[1]));
  selected=null;batch=null;
  if(view==='users'&&state.user.role==='admin')return renderUsers();
  if(view==='settings')return renderSettings();
  view='batches';state=await api('state');renderOverview();
}
function renderOverview() {
  const list=state.batches||[],total=list.reduce((s,b)=>s+Number(b.total),0),done=list.reduce((s,b)=>s+Number(b.completed),0);
  $('#main').innerHTML=`<section class="hero"><div><div class="eyebrow">Batch image & video cleanup</div><h1>Less repetition.<br>More ready-to-use media.</h1><p>Select the watermark area once, apply it across your batch, and download your finished files together.</p><button class="primary" id="new-batch" style="margin-top:24px">＋ New batch</button></div><div class="hero-symbol" aria-hidden="true">▱</div></section><div class="stats"><div class="stat"><span class="small muted">Your batches</span><strong>${list.length}</strong></div><div class="stat"><span class="small muted">Files uploaded</span><strong>${total}</strong></div><div class="stat"><span class="small muted">Files completed</span><strong>${done}</strong></div></div><div class="row spread section-head"><h2>Recent batches</h2><span class="small muted">${bytes(state.storage)} stored</span></div>${list.length?`<div class="batch-grid">${list.map(b=>`<article class="batch-card"><div class="row spread"><span class="folder" aria-hidden="true">▦</span><span class="badge ${Number(b.pending)?'processing':Number(b.completed)===Number(b.total)&&Number(b.total)?'done':''}">${Number(b.pending)?'Processing':Number(b.completed)===Number(b.total)&&Number(b.total)?'Complete':'Draft'}</span></div><h3>${esc(b.name)}</h3><p class="small muted">${b.total} file${Number(b.total)!==1?'s':''} · ${b.completed||0} completed<br>${esc(b.created_at)}</p><a class="button" href="#batch/${b.id}">Open batch</a></article>`).join('')}</div>`:'<div class="empty"><h3>Your first batch starts here</h3><p>Add one file or a whole set of images and videos. Your batches will appear here.</p><button id="empty-new" class="primary">Create a batch</button></div>'}`;
  bind('#new-batch','click',newBatch);bind('#empty-new','click',newBatch);
}
function modal(title, body, submitLabel, callback) {
  const dialog=$('#dialog'),form=$('#dialog-form');form.innerHTML=`<h2>${esc(title)}</h2>${body}<div class="form-error" id="dialog-error" role="alert"></div><div class="actions"><button type="submit" class="primary">${esc(submitLabel)}</button><button type="button" id="dialog-close">Cancel</button></div>`;
  $('#dialog-close').onclick=()=>dialog.close();form.onsubmit=async event=>{event.preventDefault();const button=$('button[type=submit]',form);button.disabled=true;try{await callback(Object.fromEntries(new FormData(form)));dialog.close();}catch(error){$('#dialog-error').textContent=error.message;}finally{button.disabled=false;}};dialog.showModal();
}
function newBatch(){modal('Create a batch','<label>Batch name<input name="name" placeholder="e.g. November social videos" maxlength="150" required autofocus></label>','Create batch',async data=>{const r=await api('batch.create',data);location.hash='batch/'+r.id;});}
async function loadBatch(id) {
  const data=await api('batch',undefined,'&id='+id);batch=data.batch;files=data.files;dirty=false;resultMode=false;selected=files.find(f=>f.kind)?.id||null;
  $('#main').innerHTML=`<a class="button quiet back-button" href="#batches">All batches</a><div class="page-heading"><div><div class="eyebrow">Batch workspace</div><h1>${esc(batch.name)}</h1><p>Upload your media, mark the fixed watermark, then process the batch.</p></div><div class="row wrap"><a id="download-zip" class="button" href="download.php?batch=${batch.id}">Download ZIP</a><button class="primary" id="process">Process batch</button></div></div><div id="worker-warning"></div><div class="work-grid"><section class="panel"><div class="panel-head row spread"><h2>Your files</h2><span class="small muted" id="file-count"></span></div><div class="panel-body"><label class="dropzone" id="dropzone"><span class="upload-symbol" aria-hidden="true">⇧</span><strong>Drop images & videos here</strong><span class="small muted">or click to choose multiple files</span><span class="note">PNG, JPG, WebP · MP4, MOV, WebM, MKV, AVI<br>Up to 100 files per batch · 2 GB per file</span><input class="file-input" id="file-input" type="file" multiple accept=".png,.jpg,.jpeg,.webp,.mp4,.mov,.webm,.mkv,.avi" aria-label="Upload images and videos"></label><div id="upload-progress" class="upload-progress" aria-live="polite"></div><div id="file-list" class="file-list"></div><div class="batch-actions"><button id="cancel-batch" class="small">Cancel pending</button><button id="delete-batch" class="quiet danger small">Delete batch</button></div></div></section><section class="panel editor" id="editor"></section></div>`;
  bind('#file-input','change',e=>uploadFiles([...e.target.files]));
  const dz=$('#dropzone');dz.addEventListener('dragover',e=>{e.preventDefault();dz.classList.add('dragging');});dz.addEventListener('dragleave',()=>dz.classList.remove('dragging'));dz.addEventListener('drop',e=>{e.preventDefault();dz.classList.remove('dragging');uploadFiles([...e.dataTransfer.files]);});
  bind('#process','click',()=>action(async()=>{const btn=$('#process');btn.disabled=true;try{if(dirty)await saveArea();const r=await api('queue',{batch:batch.id});toast(`${r.queued} file${r.queued===1?'':'s'} queued.`);await refreshBatch();}finally{updateButtons();}}));
  bind('#cancel-batch','click',()=>action(async()=>{await api('cancel',{batch:batch.id});await refreshBatch();toast('Pending processing canceled.');}));
  bind('#delete-batch','click',()=>modal('Delete this batch?',`<p>This permanently deletes <strong>${esc(batch.name)}</strong> and its uploaded and processed copies from this app. Files you uploaded from your computer stay intact.</p>`,'Delete batch',async()=>{if(uploading)throw new Error('Wait for the uploads to finish.');await api('batch.delete',{id:batch.id});location.hash='batches';}));
  renderFileList();renderEditor();setWorker(data.worker);updateButtons();
}
function setWorker(online) {
  $('#worker-state').innerHTML=workerHTML(online);state.worker=online;
  if($('#worker-warning'))$('#worker-warning').innerHTML=online?'':'<div class="notice"><strong>The background worker is offline.</strong> Start Apache and MySQL in Laragon, then double-click <strong>start-watermark-remover.cmd</strong> in the project folder. Queued files will wait safely.</div>';
}
function updateButtons(){
  if(!batch||!$('#process'))return;
  const pending=files.some(f=>['queued','processing'].includes(f.status));
  $('#process').disabled=uploading||pending||!files.some(f=>f.kind&&['ready','failed','canceled'].includes(f.status));
  $('#process').textContent=pending?'Processing…':'Process batch';$('#cancel-batch').disabled=!pending;
  $('#download-zip').classList.toggle('hidden',!files.some(f=>f.status==='done'));
  $('#delete-batch').disabled=uploading||pending;
  if($('#reset-file'))$('#reset-file').disabled=pending;
  if($('#remove-file'))$('#remove-file').disabled=pending||uploading;
  document.querySelectorAll('#editor-controls input,#editor-controls select,#save-area').forEach(el=>el.disabled=pending);
}
function renderFileList(){
  $('#file-count').textContent=`${files.length} files · ${files.filter(f=>f.status==='done').length} ready`;
  $('#file-list').innerHTML=files.length?files.map(f=>`<button class="file-card ${f.id===selected?'selected':''}" data-file="${f.id}">${f.kind?`<img src="file.php?id=${f.id}&type=thumb" alt="" loading="lazy">`:'<span class="file-placeholder">⇧</span>'}<span><span class="filename" title="${esc(f.name)}">${esc(f.name)}</span><span class="file-meta">${f.kind?`${f.width} × ${f.height} · `:''}${bytes(f.expected_bytes)}</span><span class="badge ${f.status}">${f.status==='done'?'Completed':f.status}${['processing','uploading'].includes(f.status)?' '+f.progress+'%':''}</span>${f.status==='processing'?`<div class="progress-track" style="margin-top:8px"><div class="progress-fill" style="width:${Number(f.progress)}%"></div></div>`:''}${f.error?`<span class="error-text">${esc(f.error)}</span>`:''}</span><span class="selected-dot">${f.id===selected?'✓':''}</span></button>`).join(''):'<p class="small muted" style="padding:12px 0">Your uploaded files will appear here.</p>';
  document.querySelectorAll('[data-file]').forEach(el=>el.addEventListener('click',()=>{if(dirty)return toast('Save the area before switching files.',true);selected=Number(el.dataset.file);resultMode=false;renderFileList();renderEditor();updateButtons();}));
}
function renderEditor(){
  const f=files.find(f=>f.id===selected);
  if(!f||!f.kind){$('#editor').innerHTML=`<div class="panel-head"><h2>Watermark area</h2></div><div class="empty" style="border:0"><h3>${f?'Finish this upload first':'Choose a file to begin'}</h3><p>${f?'Select the same file again to resume an interrupted upload.':'A preview will appear here. Draw a box around the visible watermark and apply it to your batch.'}</p>${f?'<button id="remove-file" class="danger">Remove file</button>':''}</div>`;bindRemove();return;}
  area={...(f.mask||batch.mask)};dirty=false;
  $('#editor').innerHTML=`<div class="panel-head"><div class="row spread"><h2>Watermark area</h2><span id="editor-status" class="badge ${f.status}">${f.status}</span></div><p class="small muted editor-meta">${esc(f.name)}</p><div class="segmented"><button id="original-tab" class="${resultMode?'':'active'}">Original</button><button id="result-tab" class="${resultMode?'active':''}" ${f.status!=='done'?'disabled':''}>Cleaned result</button></div></div><div class="preview-area" id="preview-area"></div><div id="editor-hint" class="editor-hint"></div><div class="editor-controls" id="editor-controls"><label>Watermark position<select id="preset"><option value="custom">Custom selection</option><option value="sample">Gemini sparkle · sample video</option><option value="br">Bottom right</option><option value="bl">Bottom left</option><option value="tr">Top right</option><option value="tl">Top left</option></select></label><div class="coordinates">${[['x','Left %'],['y','Top %'],['w','Width %'],['h','Height %']].map(([key,label])=>`<label>${label}<input data-coord="${key}" type="number" min="0" max="100" step="0.1" value="${(area[key]*100).toFixed(2)}"></label>`).join('')}</div><label>Apply this area to<select id="scope"><option value="batch">All files in this batch</option><option value="file" ${f.mask?'selected':''}>Only this file</option></select></label><div class="actions"><button class="primary" id="save-area">Save area</button>${f.status==='done'?`<a class="button" href="file.php?id=${f.id}&type=output&download=1">Download</a><button id="reset-file">Reprocess file</button>`:''}<button id="remove-file" class="quiet danger">Remove file</button></div><p class="note">Area positions scale with each file’s dimensions. Check portrait and landscape files separately. Reconstruction can leave a soft patch on detailed backgrounds.</p></div>`;
  bind('#original-tab','click',()=>{resultMode=false;renderPreview(f);});bind('#result-tab','click',()=>{resultMode=true;renderPreview(f);});
  bind('#preset','change',e=>{const presets={sample:{x:855/1080,y:1695/1920,w:90/1080,h:90/1920},br:{x:.87,y:.88,w:.1,h:.08},bl:{x:.03,y:.88,w:.1,h:.08},tr:{x:.87,y:.04,w:.1,h:.08},tl:{x:.03,y:.04,w:.1,h:.08}};if(presets[e.target.value]){area=presets[e.target.value];markDirty();}});
  document.querySelectorAll('[data-coord]').forEach(el=>el.addEventListener('input',()=>{area[el.dataset.coord]=Number(el.value)/100;dirty=true;$('#save-area').textContent='Save area *';paintMask();}));
  bind('#save-area','click',()=>action(async()=>{await saveArea();toast('Watermark area saved.');}));
  bind('#reset-file','click',()=>action(async()=>{if(dirty)await saveArea();await api('media.reset',{id:f.id});await refreshBatch();resultMode=false;renderEditor();toast('Ready to reprocess. Adjust the area, then choose Process batch.');}));
  bindRemove();renderPreview(f);
}
function bindRemove(){bind('#remove-file','click',()=>modal('Remove this file?','<p>The uploaded and processed copies will be deleted from this app.</p>','Remove file',async()=>{await api('media.delete',{id:selected});selected=null;await refreshBatch();}));}
function renderPreview(f){
  $('#original-tab').classList.toggle('active',!resultMode);$('#result-tab').classList.toggle('active',resultMode);
  if(resultMode){$('#preview-area').innerHTML=f.kind==='video'?`<video controls playsinline preload="metadata" src="file.php?id=${f.id}&type=output"></video>`:`<img class="result-image" src="file.php?id=${f.id}&type=output" alt="Cleaned image">`;$('#editor-hint').textContent='Review the cleaned result before downloading.';return;}
  $('#preview-area').innerHTML=`<div class="canvas-frame" id="canvas-frame"><img src="file.php?id=${f.id}&type=thumb" alt="Original media. Draw a rectangle around the watermark."><div class="mask-box" id="mask-box"></div></div>`;
  $('#editor-hint').textContent='Drag a box tightly around the watermark, including a small margin. You can also enter percentages below.';paintMask();
  const frame=$('#canvas-frame');let start=null;
  const point=e=>{const r=frame.getBoundingClientRect();return{x:Math.max(0,Math.min(1,(e.clientX-r.left)/r.width)),y:Math.max(0,Math.min(1,(e.clientY-r.top)/r.height))};};
  frame.addEventListener('pointerdown',e=>{if(files.some(m=>['queued','processing'].includes(m.status)))return;if(e.button!==0)return;start=point(e);frame.setPointerCapture(e.pointerId);});
  frame.addEventListener('pointermove',e=>{if(!start)return;const end=point(e);area={x:Math.min(start.x,end.x),y:Math.min(start.y,end.y),w:Math.abs(end.x-start.x),h:Math.abs(end.y-start.y)};markDirty();});
  frame.addEventListener('pointerup',()=>start=null);frame.addEventListener('pointercancel',()=>start=null);
}
function paintMask(){const box=$('#mask-box');if(box){box.style.left=area.x*100+'%';box.style.top=area.y*100+'%';box.style.width=area.w*100+'%';box.style.height=area.h*100+'%';}}
function markDirty(){dirty=true;$('#save-area').textContent='Save area *';document.querySelectorAll('[data-coord]').forEach(el=>el.value=(area[el.dataset.coord]*100).toFixed(2));paintMask();}
async function saveArea(){
  const scope=$('#scope')?.value||'batch';await api('mask',{batch:batch.id,id:scope==='file'?selected:0,mask:area});
  if(scope==='batch'){batch.mask={...area};files.forEach(f=>f.mask=null);}else{const f=files.find(f=>f.id===selected);if(f)f.mask={...area};}
  dirty=false;$('#save-area').textContent='Save area';
}
async function refreshBatch(){
  if(!batch||view!=='batch')return;const id=batch.id;const data=await api('batch',undefined,'&id='+id);if(!batch||batch.id!==id||view!=='batch')return;
  const old=files.find(f=>f.id===selected);files=data.files;batch=data.batch;
  const current=files.find(f=>f.id===selected);const changed=!current||!old||current.status!==old.status;
  if(!current)selected=files.find(f=>f.kind)?.id||files[0]?.id||null;
  renderFileList();if(changed&&!dirty)renderEditor();else if($('#editor-status')&&current){$('#editor-status').textContent=current.status;$('#editor-status').className='badge '+current.status;$('#result-tab').disabled=current.status!=='done';}
  setWorker(data.worker);updateButtons();
}
async function uploadFiles(incoming){
  if(uploading)return toast('An upload is already in progress.',true);if(!incoming.length)return;
  uploading=true;updateButtons();$('#file-input').disabled=true;let failed=0;
  for(let index=0;index<incoming.length;index++){
    const file=incoming[index],progress=$('#upload-progress');
    const report=(offset,label='Uploading')=>progress.innerHTML=`<strong>${label} ${index+1} of ${incoming.length}</strong><br>${esc(file.name)} · ${Math.round(offset/file.size*100)}%<div class="progress-track" style="margin-top:8px"><div class="progress-fill" style="width:${Math.min(100,offset/file.size*100)}%"></div></div>`;
    try {
      if(file.size>state.limits.file)throw new Error('This file exceeds 2 GB.');
      const start=await api('upload.start',{batch:batch.id,name:file.name,size:file.size});let offset=start.offset;report(offset);
      while(offset<file.size){
        let success=false;
        for(let attempt=0;attempt<3&&!success;attempt++){
          try{
            const chunk=file.slice(offset,Math.min(offset+4194304,file.size));const response=await fetch('api.php?action=upload.chunk&id='+start.id,{method:'POST',headers:{'X-CSRF-Token':state.csrf,'X-Upload-Offset':String(offset),'Content-Type':'application/octet-stream'},body:chunk});
            const data=await response.json();if(!response.ok)throw new Error(data.error||'Upload interrupted.');offset=data.offset;success=true;
          }catch(error){if(attempt===2)throw error;await new Promise(r=>setTimeout(r,600));const resume=await api('upload.offset',undefined,'&id='+start.id);offset=resume.offset;if(offset>=file.size)success=true;}
        }
        report(offset);
      }
      report(file.size,'Validating');await api('upload.finish',{id:start.id});await refreshBatch();
    }catch(error){failed++;toast(file.name+': '+error.message,true);}
  }
  uploading=false;$('#file-input').disabled=false;$('#file-input').value='';$('#upload-progress').textContent=failed?`${incoming.length-failed} uploaded; ${failed} failed. Select interrupted files again to resume, or remove invalid files.`:`${incoming.length} file${incoming.length===1?'':'s'} uploaded. Review the watermark area, then process your batch.`;
  await action(refreshBatch);updateButtons();
}
async function renderUsers(){
  const data=await api('users');$('#main').innerHTML=`<div class="page-heading"><div><div class="eyebrow">Administration</div><h1>One workspace. Private logins.</h1><p>Create accounts for your team. Each person sees only their own media and batches.</p></div><button class="primary" id="add-user">＋ Add user</button></div><div class="panel table-wrap"><table class="users-table"><thead><tr><th>User</th><th>Role</th><th>Status</th><th>Access</th></tr></thead><tbody>${data.users.map(u=>`<tr><td><strong>${esc(u.name)}</strong><span class="muted">${esc(u.email)}</span></td><td>${esc(u.role)}</td><td><span class="badge ${u.active?'done':''}">${u.active?'Active':'Disabled'}</span></td><td>${u.id===state.user.id?'<span class="muted">Your account</span>':`<button class="small" data-toggle-user="${u.id}">${u.active?'Disable':'Enable'}</button>`}</td></tr>`).join('')}</tbody></table></div>`;
  bind('#add-user','click',()=>modal('Add a user','<label>Name<input name="name" maxlength="100" required></label><label>Email address<input type="email" name="email" maxlength="190" autocomplete="off" required></label><label>Initial password<input type="password" name="password" minlength="12" maxlength="72" autocomplete="new-password" required><span class="note">At least 12 characters. The user can change this in Settings.</span></label><label>Role<select name="role"><option value="user">User</option><option value="admin">Administrator</option></select></label>','Create user',async d=>{await api('user.create',d);await renderUsers();toast('User created.');}));
  document.querySelectorAll('[data-toggle-user]').forEach(el=>el.addEventListener('click',()=>action(async()=>{await api('user.toggle',{id:Number(el.dataset.toggleUser)});await renderUsers();})));
}
function renderSettings(){
  $('#main').innerHTML=`<div class="page-heading"><div><div class="eyebrow">Make yourself at home</div><h1>Settings & help</h1><p>Your account and a quick guide to cleaner results.</p></div></div><div class="settings-grid"><section class="panel"><div class="panel-head"><h2>Change your password</h2></div><form class="panel-body stack" id="password-form"><label>Current password<input type="password" name="current" autocomplete="current-password" required></label><label>New password<input type="password" name="password" minlength="12" maxlength="72" autocomplete="new-password" required></label><label>Confirm new password<input type="password" name="confirm" minlength="12" maxlength="72" autocomplete="new-password" required></label><p class="note">Use 12–72 characters. Other sessions will be signed out.</p><button class="primary" type="submit">Update password</button></form></section><section class="panel"><div class="panel-head"><h2>From upload to finished file</h2></div><div class="panel-body"><ol class="help-steps"><li><strong>Create a batch.</strong> Upload one or many images and videos.</li><li><strong>Select the watermark.</strong> Draw a tight box with a small margin. The sample preset matches your freelancer video.</li><li><strong>Save the area.</strong> Apply it to the whole batch or just the selected file. Check files with different layouts.</li><li><strong>Process and review.</strong> Compare the original with the cleaned result, then download individual files or a ZIP.</li></ol></div></section><section class="panel"><div class="panel-head"><h2>Local processing</h2></div><div class="panel-body stack"><p>Start Apache and MySQL in Laragon. Double-click <strong>start-watermark-remover.cmd</strong> to open this app and start its background worker.</p><p class="small muted">Uploads continue in 4 MB chunks. If interrupted, select the same file in the same batch to resume. Keep this tab open until uploads finish. Queued processing continues after you close the tab.</p><p class="small muted">PNG, JPEG and WebP images export to PNG. Videos export to H.264 MP4 with AAC audio. Maximum 2 GB per file, 100 files per batch, 50 megapixels and six hours per video. Each account has a 20 GB upload allowance; processing outputs also count toward future uploads.</p></div></section><section class="panel"><div class="panel-head"><h2>What to expect</h2></div><div class="panel-body stack"><p>This tool reconstructs a <strong>fixed visible watermark area</strong> using nearby pixels. It works best on small marks over simple backgrounds; detailed areas may show softness or smearing.</p><p class="small muted">It does not track moving watermarks or promise to remove Google's invisible <a href="https://deepmind.google/models/synthid/" target="_blank" rel="noopener">SynthID watermark</a>. Use media you own or have permission to edit. Original uploads are preserved until you delete them.</p><p class="small muted">This is a local application, independent of Google. HDR and animated images are not supported; use SDR media for predictable colors. Odd video dimensions are padded by one pixel for compatibility.</p></div></section></div>`;
  bind('#password-form','submit',e=>{e.preventDefault();action(async()=>{const d=Object.fromEntries(new FormData(e.target));if(d.password!==d.confirm)throw new Error('The new passwords do not match.');await api('password',d);e.target.reset();toast('Password updated.');});});
}
window.addEventListener('hashchange',()=>action(route));
window.addEventListener('beforeunload',e=>{if(uploading||dirty){e.preventDefault();e.returnValue='';}});
setInterval(async()=>{if(pollBusy||uploading||!state?.user||view!=='batch')return;pollBusy=true;try{await refreshBatch();}catch(error){if($('#worker-state'))$('#worker-state').textContent='Connection interrupted';}finally{pollBusy=false;}},2500);
init();
