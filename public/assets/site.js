'use strict';
(() => {
  if(/^#(?:batch\/\d+|home|downloads|account|team|setup|billing|admin|signup|login|invite\/|verify\/|reset\/)/.test(location.hash)){location.replace('app.php'+location.hash);return;}
  const find=id=>document.getElementById(id);
  
  const picker=find('landing-files');if(!picker)return;
  const modes = {
    images: {accept:'.png,.jpg,.jpeg,.webp',extensions:/\.(png|jpe?g|webp)$/i,button:find('tab-images').dataset.pickerLabel || 'Choose images',formats:'JPG, PNG, WebP · Up to 2 GB per file'},
    videos: {accept:'.mp4,.mov,.webm,.mkv,.avi',extensions:/\.(mp4|mov|webm|mkv|avi)$/i,button:find('tab-videos').dataset.pickerLabel || 'Choose videos',formats:'MP4, MOV, WebM, MKV, AVI · Up to 2 GB per file'}
  };
  let mode='videos',selectionMode='videos',pending=[],authMode='register',busy=false,csrf='',registration=true;
  const dialog=find('creator-dialog'),form=find('creator-form');
  function notice(message,error=false){find('landing-status').textContent=message;find('landing-status').classList.toggle('error',error);}
  function lock(value){busy=value;[find('choose-media'),find('continue-media'),form.querySelector('button[type=submit]'),find('creator-switch'),find('creator-close')].filter(Boolean).forEach(button=>button.disabled=value);}
  async function request(endpoint,action,data){const response=await fetch(endpoint+'?action='+action,data===undefined?{credentials:'same-origin'}:{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify(data)});let body;try{body=await response.json();}catch{throw new Error('The studio is temporarily unavailable. Your selection is still here. Please try again.');}if(body.csrf)csrf=body.csrf;if(body.upgrade_required)throw new Error('The application update needs an owner to finish setup at upgrade.php. Your selection is still here.');if(!response.ok)throw new Error(body.error||'Please try again.');return body;}
  function setMode(next){if(busy)return;mode=next;picker.accept=modes[mode].accept;find('choose-media-label').textContent=modes[mode].button;find('media-formats').textContent=modes[mode].formats;find('media-panel').setAttribute('aria-labelledby','tab-'+mode);document.querySelectorAll('[data-media-mode]').forEach(button=>{const active=button.dataset.mediaMode===mode;button.setAttribute('aria-selected',String(active));button.tabIndex=active?0:-1;});notice('');}
  const modeTabs = [...document.querySelectorAll('[data-media-mode]')];
  modeTabs.forEach((button,index) => {
    button.addEventListener('click',() => setMode(button.dataset.mediaMode));
    button.addEventListener('keydown',event => {
      if (!['ArrowLeft','ArrowRight','Home','End'].includes(event.key)) return;
      event.preventDefault();
      const next = event.key === 'Home' ? modeTabs[0] : event.key === 'End' ? modeTabs[modeTabs.length-1] : modeTabs[(index+1)%modeTabs.length];
      setMode(next.dataset.mediaMode);
      next.focus();
    });
  });
  function renderSelection(){const selected=find('selected-media');selected.hidden=!pending.length;find('selected-count').textContent=pending.length+' '+(pending.length===1?'file':'files')+' selected';find('selected-names').textContent=pending.map(file=>file.name).join(', ');find('creator-files').textContent=pending.length+' selected '+(pending.length===1?'file is':'files are')+' ready. Upload starts after you sign in.';}
  function updateCreatorWorkspace(){
    const show=authMode==='register',group=find('creator-workspace-field'),company=find('creator-organization'),organization=show&&!!find('creator-team-workspace')?.checked;
    if(group){group.hidden=!show;group.disabled=!show;}
    if(find('creator-org-field'))find('creator-org-field').hidden=!organization;
    if(company){company.disabled=!organization;company.required=organization;}
  }
  for(const id of ['creator-personal-workspace','creator-team-workspace'])find(id)?.addEventListener('change',updateCreatorWorkspace);
  function showAuth(next){authMode=next;find('creator-code-field').hidden=true;find('creator-code').disabled=true;find('creator-code').required=false;for(const id of ['creator-email','creator-password']){find(id).disabled=false;find(id).parentElement.hidden=false;}find('creator-title').textContent=next==='register'?'Create your creator account':'Welcome back';find('creator-name-field').hidden=next!=='register';find('creator-name').required=next==='register';find('creator-password').minLength=next==='register'?12:1;find('creator-password').autocomplete=next==='register'?'new-password':'current-password';find('creator-password-help').hidden=next!=='register';find('creator-submit').textContent=next==='register'?'Create account & open studio':'Sign in & open studio';find('creator-switch').textContent=next==='register'?'Already have an account? Sign in':'New here? Create an account';find('creator-switch').hidden=next==='login'&&!registration;find('creator-error').textContent='';updateCreatorWorkspace();if(!dialog.open)dialog.showModal();}
  function showMfa(){authMode='mfa';updateCreatorWorkspace();find('creator-title').textContent='Verify your sign-in';find('creator-name-field').hidden=true;find('creator-name').required=false;for(const id of ['creator-email','creator-password']){find(id).disabled=true;find(id).parentElement.hidden=true;}find('creator-password-help').hidden=true;find('creator-code-field').hidden=false;find('creator-code').disabled=false;find('creator-code').required=true;find('creator-code').value='';find('creator-submit').textContent='Verify & open studio';find('creator-switch').hidden=false;find('creator-switch').textContent='Use a different account';find('creator-code').focus();}
  async function advance(){
    if(busy||!pending.length)return;
    lock(true);notice('Preparing your workspace…');
    try{
      const current=await request('api.php','state');
      if(current.setup||current.user){await openStudio();return;}
      const catalog=await request('product-api.php','catalog');
      registration=catalog.registration;
      notice('Your files are selected. Sign in to start uploading.');
      showAuth(registration?'register':'login');
    }catch(error){notice(error.message,true);}finally{lock(false);}
  }
  function selectFiles(files){if(busy||!files.length)return;const wrong = files.find(file => !Object.values(modes).some(type => type.extensions.test(file.name)));
    if (wrong) return notice(wrong.name + ' is not a supported image or video.', true);
    const hasVideo = files.some(file => modes.videos.extensions.test(file.name));
    const hasImage = files.some(file => modes.images.extensions.test(file.name));
    if (!(hasVideo && hasImage)) setMode(hasVideo ? 'videos' : 'images');
    if(files.length>100)return notice('Choose up to 100 files in one batch.',true);if(files.some(file=>file.size<1||file.size>2147483648))return notice('Each file must be between 1 byte and 2 GB.',true);pending=files;selectionMode=hasImage && hasVideo ? 'mixed' : mode;renderSelection();void advance();}
  find('choose-media').addEventListener('click',()=>{if(!busy){picker.value='';picker.click();}});
  picker.addEventListener('change',()=>selectFiles([...picker.files]));
  find('continue-media').addEventListener('click',()=>void advance());
  find('clear-media').addEventListener('click',()=>{if(busy)return;pending=[];picker.value='';renderSelection();notice('Selection cleared.');});
  const drop=find('media-panel');drop.addEventListener('dragover',event=>{event.preventDefault();if(!busy)drop.classList.add('dragging');});drop.addEventListener('dragleave',()=>drop.classList.remove('dragging'));drop.addEventListener('drop',event=>{event.preventDefault();drop.classList.remove('dragging');selectFiles([...event.dataTransfer.files]);});
  find('creator-switch').addEventListener('click',()=>{if(!busy){if(authMode==='mfa'){void request('api.php','login.cancel',{});showAuth('login');}else showAuth(authMode==='register'?'login':'register');}});
  find('creator-close').addEventListener('click',()=>{if(!busy)dialog.close();});dialog.addEventListener('cancel',event=>{if(busy)event.preventDefault();});
  form.addEventListener('submit',async event=>{event.preventDefault();if(busy)return;lock(true);find('creator-error').textContent='';const selectedMode=authMode;try{await request('api.php','state');const data={email:find('creator-email').value.trim(),password:find('creator-password').value};if(selectedMode==='register'){data.name=find('creator-name').value.trim();data.workspace_type=find('creator-team-workspace')?.checked?'organization':'creator';data.timezone=Intl.DateTimeFormat().resolvedOptions().timeZone||'Asia/Kolkata';if(data.workspace_type==='organization')data.organization_name=find('creator-organization').value.trim();}const result=await request(selectedMode==='register'?'product-api.php':'api.php',selectedMode==='register'?'register':selectedMode==='mfa'?'login.mfa':'login',selectedMode==='mfa'?{code:find('creator-code').value.trim()}:data);if(result.mfa_required){showMfa();return;}form.reset();await openStudio();}catch(error){find('creator-error').textContent=error.message;}finally{lock(false);}});
  const loaded=new Map();
  function loadStyle(href){if(loaded.has(href))return loaded.get(href);const promise=new Promise((resolve,reject)=>{const link=document.createElement('link');link.rel='stylesheet';link.href=href;link.onload=resolve;link.onerror=()=>{loaded.delete(href);link.remove();reject(new Error('Could not load the studio styles. Please try again.'));};document.head.append(link);});loaded.set(href,promise);return promise;}
  function loadScript(src){if(loaded.has(src))return loaded.get(src);const promise=new Promise((resolve,reject)=>{const script=document.createElement('script');script.src=src;script.onload=resolve;script.onerror=()=>{loaded.delete(src);script.remove();reject(new Error('Could not load the studio. Keep this tab open and try again.'));};document.head.append(script);});loaded.set(src,promise);return promise;}
  async function openStudio(){
    // Keep File objects in this document; a full navigation would discard them.
    const nextFiles=pending.slice();
    const styles=['assets/app.css','assets/studio.css?v=8.4','assets/typography.css?v=8.2','assets/workspace.css?v=10','assets/workspace-views.css?v=10','assets/workspace-auth.css?v=10','assets/revupix-studio.css?v=20261203.1','assets/workspaces.css?v=20261203.1','assets/workspace-polish.css?v=20261203.1'];
    await Promise.all(styles.map(loadStyle));
    for (const name of ['pages','admin','experience','suite','brand-workspace','workspaces','saas-console']) await loadScript('assets/'+name+'.js?v=20261203.1');
    const shell=await fetch('studio-shell.php',{credentials:'same-origin'});if(!shell.ok)throw new Error('Could not open the studio. Please try again.');const markup=await shell.text();
    window.watermarkLaunch={files:nextFiles,mediaMode:selectionMode};pending=[];
    dialog.close();document.querySelectorAll('link[data-site-style]').forEach(link=>link.remove());document.body.className='studio-page';document.body.innerHTML=markup;document.title='Studio · '+(find('app')?.dataset?.productName || 'Revupix');history.replaceState(null,'','app.php#home');window.scrollTo(0,0);
    async function startStudio() {
      await loadScript('assets/v8.js?v=20261203.1');
      await loadScript('assets/workspace-sample.js?v=20261203.1');
      await loadScript('assets/studio.js?v=20261203.1');
    }
    try{await startStudio();}catch(error){const host=find('app');host.textContent=error.message;const retry=document.createElement('button');retry.textContent='Retry opening studio';retry.addEventListener('click',async()=>{retry.disabled=true;try{await startStudio();}catch(e){host.firstChild.textContent=e.message;retry.disabled=false;}});host.append(retry);}
  }
  window.addEventListener('beforeunload',event=>{if(pending.length||window.watermarkLaunch?.files?.length){event.preventDefault();event.returnValue='';}});
  setMode('videos');
})();
