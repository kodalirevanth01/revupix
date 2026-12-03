'use strict';

// One navigation catalogue for the sidebar, mobile menu, tool finder and page titles.
const studioDestinations=[
 ['dashboard','Home','Your next step and recent work.','grid','main','overview'],
 ['batch','Add watermarks','Watermark one video or a whole collection.','video','main','batch short long portrait landscape QR'],
 ['library','Files & logos','Find your uploaded videos, images and logos.','image','main','media library upload originals'],
 ['exports','Downloads','Check progress and download finished files.','download','main','exports queue completed'],
 ['storage','Storage & cleanup','Delete files you no longer need and manage backups.','box','manage','delete free space backup restore'],
 ['knowledge','Help & guides','Step-by-step instructions for every feature.','help','manage','knowledge base learn'],
 ['settings','Settings','Your account, security and processing status.','settings','manage','password sessions recovery'],
 ['projects','Single-file editor','Edit one image or video, or reopen a saved project.','folder','create','projects trim crop audio'],
 ['presets','Saved watermark styles','Reuse an arrangement of logos and text.','layers','create','presets'],
 ['brands','Brand kits','Keep logos and reusable brand assets together.','layers','create','branding'],
 ['premium/assets','Fonts & animated logos','Add custom fonts, SVG logos and reusable lower thirds.','image','create','brand assets'],
 ['premium/captions','Subtitles & translation','Create and review captions for your videos.','video','create','speech transcribe languages'],
 ['premium/smart','Smart placement & checks','Suggest logo positions and inspect export quality.','spark','create','analysis faces QR quality'],
 ['premium/downloads','ZIP downloads','Prepare and download all your finished files together.','zip','share','archives ZIP64 batch'],
 ['premium/drive','Google Drive','Save completed videos to your Google Drive.','upload','share','cloud auto upload'],
 ['reviews','Private reviews','Discuss work with other studio members.','users','share','internal review comments'],
 ['premium/clients','Client review links','Share an expiring link for client feedback.','eye','share','guest comparison approval'],
 ['premium/teams','Teams & shared work','Publish versions and share work with teammates.','users','share','folders collaboration'],
 ['premium/automation','Watch folders','Automatically process new videos in a folder.','refresh','automate','automatic import'],
 ['premium/integrations','Connected services & API','Configure optional cloud services and callbacks.','bolt','automate','S3 WebDAV webhook token translation'],
 ['tasks','Background tasks','Check captions, backups and other processing tasks.','clock','automate','studio tasks queue'],
 ['premium/storage','Recycle bin & storage rules','Restore deleted files, empty the bin or set retention.','trash','manage','delete quota duplicates cleanup'],
 ['premium/performance','Processing settings','Check encoders and parallel export capacity.','settings','manage','GPU hardware workers performance'],
 ['premium/notifications','Activity & notifications','Read completion notices and manage notifications.','clock','manage','alerts'],
 ['admin','Users & logins','Create and manage separate studio accounts.','users','manage','administration members']
].map(([route,title,description,ic,category,keywords])=>({route,title,description,ic,category,keywords}));
const studioCategories=[['create','Create & edit'],['share','Save & share'],['automate','Automation'],['manage','Manage studio']];
let studioToolCategory='create',studioToolQuery='',studioStep=1,studioLastWorkspace=null,studioUiOwner=null;
const studioUiBase={render,refresh,heading,batchRender,batchRenderRuns,exportsPage,storagePage};
const studioAllowed=()=>studioDestinations.filter(d=>d.route!=='admin'||user?.role==='admin');
const studioRoute=()=>page==='premium'?'premium/'+premiumSection:page==='editor'&&editor?.id?'project/'+editor.id:page;
const studioDestination=route=>studioDestinations.find(d=>d.route===route);
function studioGroup(){
 if(['batch','projects','presets','editor'].includes(page))return 'batch';
 if(['library','brands'].includes(page)||studioRoute()==='premium/assets')return 'library';
 if(page==='exports'||['premium/downloads','premium/drive'].includes(studioRoute()))return 'exports';
 if(page==='storage'||studioRoute()==='premium/storage')return 'storage';
 if(['settings','admin','tasks'].includes(page)||['premium/performance','premium/notifications'].includes(studioRoute()))return 'settings';
 return ['dashboard','knowledge'].includes(page)?page:'tools';
}
function studioGoButton(route,label,cls='small',ic=null){return button('studio-go',esc(label||studioDestination(route)?.title||route),ic,cls,`data-route="${esc(route)}"`);}
function studioNavigationButton(route,label,ic,mobile=false){const current=studioGroup()===route;return `<button type="button" data-action="studio-go" data-route="${route}" class="${current?'active':''}" ${current?'aria-current="page"':''} title="${esc(label)}">${icon(ic)}<span>${esc(label)}</span>${mobile?`<b class="mobile-label">${esc(route==='batch'?'Watermark':route==='library'?'Files':label)}</b>`:''}</button>`;}
function studioPageTabs(){
 const group=studioGroup();let routes=[];
 if(group==='batch')routes=['batch','projects','presets'];
 if(group==='library')routes=['library','brands','premium/assets'];
 if(group==='exports')routes=['exports','premium/downloads','premium/drive'];
 if(group==='storage')routes=['storage','premium/storage'];
 if(group==='settings')routes=['settings',...(user.role==='admin'?['admin']:[]),'premium/performance','tasks','premium/notifications'];
 if(!routes.length||page==='editor')return '';
 return `<nav class="studio-page-tabs" aria-label="Related pages">${routes.map(r=>`<button type="button" data-action="studio-go" data-route="${r}" ${studioRoute()===r?'class="active" aria-current="page"':''}>${esc(studioDestination(r).title)}</button>`).join('')}</nav>`;
}
shell=function(content){
 const title=studioDestination(studioRoute())?.title||(page==='editor'?'Single-file editor':'More tools');
 const active=data.jobs.filter(j=>['queued','processing'].includes(j.status)).length;
 app.innerHTML=`<div class="app-shell studio-simple"><a class="studio-skip" href="#studio-content" data-action="studio-skip">Skip to content</a><aside class="sidebar"><a class="brand" href="#dashboard" data-action="studio-go" data-route="dashboard"><span class="brand-symbol">w<span>·</span></span><span class="brand-name">watermark<small>STUDIO</small></span></a><div class="nav-label">YOUR WORK</div><nav class="nav studio-primary" aria-label="Main navigation">${[['dashboard','Home','grid'],['batch','Add watermarks','video'],['library','Files & logos','image'],['exports','Downloads','download']].map(a=>studioNavigationButton(...a,true)).join('')}<button type="button" class="mobile-more" data-action="studio-menu" aria-label="More navigation">${icon('more')}<b class="mobile-label">More</b></button></nav><div class="nav-divider"></div><nav class="nav secondary" aria-label="Studio navigation">${studioNavigationButton('storage','Storage & cleanup','box')}${studioNavigationButton('tools','More tools','grid')}${studioNavigationButton('knowledge','Help & guides','help')}</nav><div class="sidebar-bottom"><div class="studio-engine"><span class="dot" style="color:${data.worker_online?'#b3edbd':'#d6b877'}"></span><span>${data.worker_online?active?`${active} exports in progress`:'Ready to process videos':'Processing worker offline'}</span></div>${studioNavigationButton('settings','Settings','settings')}<div class="studio-user"><span class="avatar">${esc(initials(user.name))}</span><span><strong>${esc(user.name)}</strong><small>${user.role==='admin'?'Administrator':'Member'}</small></span></div></div></aside><header class="topbar"><div class="breadcrumb"><strong>${esc(title)}</strong></div><div class="top-actions">${button('studio-find','Find a tool','search','ghost small')}${studioGoButton('knowledge','Help','ghost small','help')}<button type="button" class="avatar top-avatar" data-action="studio-go" data-route="settings" aria-label="Account settings">${esc(initials(user.name))}</button></div></header><main id="studio-content" tabindex="-1" class="main ${page==='editor'?'editor-main':''}">${studioPageTabs()}${content}</main></div>`;
};
heading=function(title,subtitle,...rest){
 const labels={
  'Batch studio':['Add watermarks','Add your videos, arrange the logos, then create your downloads.'],
  'Your projects':['Single-file editor','Open a saved project, or start with one image or video.'],
  'Media library':['Files & logos','Your uploaded originals and logos, all in one place.'],
  'Your signature, saved.':['Saved watermark styles','Reuse a watermark arrangement in another project.'],
  'Exports':['Downloads','Track progress, preview your results and save finished files.'],
  'Storage':['Storage & cleanup','Remove files you no longer need to free space.'],
  'Administration':['Users & logins','Give each person their own private studio account.'],
  'Reviews':['Private reviews','Review work with other studio members.'],
  'Studio settings':['Settings','Manage your account and studio preferences.'],
  'Studio tasks':['Background tasks','Check the progress of captions, backups and other jobs.'],
  'Knowledge base':['Help & guides','Find a clear answer or follow a step-by-step guide.']
 };
 if(labels[title])[title,subtitle]=labels[title];
 return studioUiBase.heading(title,subtitle,...rest);
};
refresh=async function(){await studioUiBase.refresh();if(studioUiOwner!==Number(user.id)){studioUiOwner=Number(user.id);studioStep=1;studioLastWorkspace=null;studioToolQuery='';studioToolCategory='create';}};
dashboard=function(){
 const ready=data.jobs.filter(j=>j.status==='completed'),active=data.jobs.filter(j=>['queued','processing'].includes(j.status));
 shell(`${heading('Make your videos yours.','Add a logo to one video or many. Start here and follow three simple steps.')}<section class="studio-start"><div><span class="eyebrow">START A WATERMARK JOB</span><h2>Your videos. Your logo.<br>Ready to share.</h2><p>Upload your videos together. Arrange watermarks for vertical, horizontal and square formats, then download the results.</p><div class="row wrap">${studioGoButton('batch','Watermark videos','primary','plus')}${studioGoButton('projects','Edit one image or video','ghost','arrow')}</div></div><ol class="studio-start-steps"><li><span>1</span><div><strong>Add videos</strong><p>Upload new files or choose from your library.</p></div></li><li><span>2</span><div><strong>Place watermarks</strong><p>Add logos or QR codes and check each format.</p></div></li><li><span>3</span><div><strong>Export & download</strong><p>Save files together, or send them to Google Drive.</p></div></li></ol></section><div class="studio-shortcuts">${[['exports',ready.length+' files ready','Preview and download your results.','download'],['library',data.assets.length+' files in your library','Reuse videos, images and logos.','image'],['storage','Free up storage','Clean up files when you are finished.','box']].map(([r,t,d,i])=>`<button type="button" data-action="studio-go" data-route="${r}">${icon(i)}<span><strong>${esc(t)}</strong><small>${esc(d)}</small></span>${icon('chevron')}</button>`).join('')}</div>${active.length?`<div class="studio-running">${icon('clock')}<span>${active.length} exports are queued or processing.</span>${studioGoButton('exports','View progress','small')}</div>`:''}<section class="studio-recent"><div class="section-heading"><h2>Continue a project</h2>${studioGoButton('projects','View saved projects','small ghost','arrow')}</div>${data.projects.length?`<div class="project-grid">${data.projects.slice(0,3).map(projectCard).join('')}</div>`:'<div class="panel"><p>Your saved projects will appear here. For several videos, start with <strong>Watermark videos</strong> above.</p></div>'}</section><div class="studio-help-strip">${icon('help')}<div><strong>Need a hand?</strong><p>Learn how to watermark, download, save to Drive or clean up.</p></div>${studioGoButton('knowledge','Open the guide','small')}</div>${footer()}`);
};
function studioToolCards(items){return items.map(d=>`<button type="button" class="studio-tool-card" data-action="studio-go" data-route="${d.route}"><span class="studio-tool-icon">${icon(d.ic)}</span><span><strong>${esc(d.title)}</strong><small>${esc(d.description)}</small></span>${icon('arrow')}</button>`).join('');}
function studioToolMatches(query,category=null){const q=query.trim().toLowerCase();return studioAllowed().filter(d=>(q||!category||d.category===category)&&(!q||(d.title+' '+d.description+' '+d.keywords).toLowerCase().includes(q)));}
function studioToolsPage(){
 const matches=studioToolMatches(studioToolQuery,studioToolCategory);
 shell(`${heading('More tools','Choose a task. Everything in the studio is still here.')}<label class="studio-tool-search" for="studio-tool-search">${icon('search')}<span class="sr-only">Search all tools</span><input id="studio-tool-search" type="search" value="${esc(studioToolQuery)}" placeholder="Find captions, teams, backups…"></label><nav class="studio-tool-categories" aria-label="Tool categories">${studioCategories.map(([id,label])=>button('studio-category',label,null,studioToolCategory===id&&!studioToolQuery?'active':'',`data-category="${id}" ${studioToolCategory===id&&!studioToolQuery?'aria-current="true"':''}`)).join('')}</nav><p class="studio-results-note" role="status">${studioToolQuery?`${matches.length} matching tools`:(studioCategories.find(c=>c[0]===studioToolCategory)?.[1]||'Tools')}</p><div class="studio-tool-grid">${studioToolCards(matches)||'<div class="panel"><h2>No matching tools</h2><p>Try a shorter word, such as logo, download or storage.</p></div>'}</div>${footer()}`);
}
function studioFind(){openModal('Find a tool',`<label class="field" for="studio-find-input">What would you like to do?<input id="studio-find-input" type="search" placeholder="Try watermark, delete, Drive or users" autocomplete="off"></label><div id="studio-find-results" class="studio-find-results">${studioToolCards(studioAllowed().filter(d=>['batch','exports','library','storage','premium/drive','knowledge'].includes(d.route)))}</div>`);$('#studio-find-input').focus();}
render=function(){if(!user)return;if(page==='tools'||page==='premium'&&premiumSection==='overview')studioToolsPage();else studioUiBase.render();};
premiumRender=function(){
 if(!premiumState)return;
 if(premiumSection==='overview'){studioToolsPage();return;}
 const destination=studioDestination('premium/'+premiumSection);
 if(!destination){premiumSection='overview';studioToolsPage();return;}
 window.history.replaceState(null,'','#premium/'+premiumSection);
 shell(`${studioGroup()==='tools'?`<div class="studio-back">${studioGoButton('tools','All tools','ghost small','back')}</div>`:''}${heading(destination.title,destination.description,'p-refresh','Refresh','refresh')}<div class="premium-section">${premiumContent(premiumState)}</div>${footer()}`);
 if(premiumSection==='teams'&&!premiumTeams)premiumLoadTeams();
};
function studioMissingWatermarks(){
 if(!batchWorkspace)return [];
 const outputs=premiumBatchDefaults().outputs,formats=new Set(outputs.filter(f=>f!=='original'));
 if(outputs.includes('original'))batchVideos().forEach(v=>formats.add(batchFormat(v)));
 return [...formats].filter(f=>!batchLayers(f).some(l=>l.visible!==false&&Number(l.opacity)>0));
}
document.addEventListener('click',event=>{
 if(!event.target.closest('[data-action="batch-apply"]')||!studioMissingWatermarks().length)return;
 event.preventDefault();event.stopImmediatePropagation();studioStep=2;batchRender();toast('Add a logo or QR code to each format before exporting.',true);
},true);
function studioSetStep(step){
 if(step===3&&studioMissingWatermarks().length){toast('Add a logo or QR code to each format before exporting.',true);return;}
 if(step>1&&!batchVideos().length){toast('Add at least one video before placing watermarks.',true);return;}
 studioStep=step;batchRender();
 const behavior=window.matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth';
 $('.studio-workflow')?.scrollIntoView({behavior,block:'start'});
}
batchRender=function(){
 if(!batchWorkspace)return;
 if(studioLastWorkspace!==null&&batchWorkspace.id!==studioLastWorkspace&&batchWorkspace.id===0)studioStep=1;
 if(!batchVideos().length)studioStep=1;
 studioLastWorkspace=batchWorkspace.id;
 studioUiBase.batchRender();
 $('.batch-steps')?.remove();
 $('.page-heading [data-action="batch-upload-videos"]')?.remove();
 const toolbar=$('.batch-toolbar'),videos=toolbar?.nextElementSibling,layouts=$('.batch-layout-section'),apply=$('.batch-apply'),downloads=$('#batch-runs')?.closest('section');
 if(!toolbar||!videos||!layouts||!apply)return;
 if(downloads){$('h2',downloads).textContent='Your results';const note=$('p',downloads);if(note)note.textContent='Download videos individually or prepare one ZIP. Prepared ZIPs remain available for seven days.';}
 const intro=$(':scope > .row p',videos);if(intro)intro.textContent='Vertical and horizontal videos can be processed together. Your originals stay unchanged.';
 toolbar.querySelector('[data-page="admin"]')?.remove();
 const saved=document.createElement('details');saved.className='studio-saved-work';saved.innerHTML='<summary>Save or reopen a watermark job</summary>';toolbar.before(saved);saved.append(toolbar);
 $('.page-heading').insertAdjacentHTML('afterend',`<nav class="studio-workflow" aria-label="Watermark steps">${[[1,'Add videos'],[2,'Place watermarks'],[3,'Export & download']].map(([n,label])=>`<button type="button" data-action="studio-step" data-step="${n}" ${n===studioStep?'class="active" aria-current="step"':''}><span>${n}</span><strong>${label}</strong></button>`).join('')}</nav>`);
 videos.hidden=studioStep!==1;layouts.hidden=studioStep!==2;apply.hidden=studioStep!==3;if(downloads)downloads.hidden=studioStep!==3;
 videos.insertAdjacentHTML('afterbegin',`<div class="studio-step-heading"><span class="eyebrow">STEP 1 OF 3</span><h2>Choose your videos</h2><p>You can select several videos in one upload.</p>${button('batch-upload-videos','Upload videos','upload','primary')}</div>`);
 const videoTitle=$('h2',videos.querySelector('.row.between'));if(videoTitle)videoTitle.textContent=`Selected videos (${batchVideos().length} / 50)`;
 layouts.insertAdjacentHTML('afterbegin','<div class="studio-step-heading"><span class="eyebrow">STEP 2 OF 3</span><h2>Place your watermarks</h2><p>Add one or more logos, then drag them on each format preview. Your layout scales to each video.</p></div>');
 const note=$('.premium-note',apply);
 if(note){
  const preview=$('[data-action="p-batch-preview"]',note),guides=$('[data-action="p-batch-guides"]',note);
  const previewBar=document.createElement('div');previewBar.className='studio-preview-actions row wrap';if(preview)previewBar.append(preview);if(guides)previewBar.append(guides);layouts.append(previewBar);
  const advanced=document.createElement('details');advanced.className='studio-advanced';advanced.innerHTML='<summary>Optional: formats, captions, timing & animation</summary>';note.before(advanced);advanced.append(note);
 }
 const a=premiumBatchDefaults(),formatNames={original:'Original video formats',portrait:'Vertical (9:16)',landscape:'Horizontal (16:9)',square:'Square (1:1)'};
 apply.insertAdjacentHTML('afterbegin',`<div class="studio-step-heading"><span class="eyebrow">STEP 3 OF 3</span><h2>Ready to create your videos?</h2><p><strong>${batchVideos().length} videos</strong> · ${a.outputs.map(f=>formatNames[f]||esc(f)).join(', ')}. Logos use the layout for each video's format.</p></div>`);
 const applyButton=$('[data-action="batch-apply"]',apply);if(applyButton)applyButton.innerHTML=icon('bolt')+'Create watermarked videos';
 const footer=document.createElement('div');footer.className='studio-step-footer';footer.innerHTML=`${studioStep>1?button('studio-step','Back', 'back','',`data-step="${studioStep-1}"`):'<span>Original files stay in your library.</span>'}${studioStep<3?button('studio-step',studioStep===1?'Next: Place watermarks':'Next: Export videos','arrow','primary',`data-step="${studioStep+1}" ${studioStep===1&&!batchVideos().length?'disabled':''}`):studioGoButton('exports','View all downloads','small','download')}`;
 [videos,layouts,apply][studioStep-1].after(footer);
};
batchRenderRuns=function(){studioUiBase.batchRenderRuns();const empty=$('#batch-runs > p');if(empty&&empty.textContent.includes('click Apply'))empty.textContent='Your results will appear here after you choose Create watermarked videos.';};
exportsPage=function(){
 studioUiBase.exportsPage();
 $$('button[data-action=review-job]').forEach(el=>{el.innerHTML=icon('play')+'Preview';});
 const recycle=$('[data-action=delete-selected-exports]');if(recycle)recycle.innerHTML=icon('trash')+'Recycle selected';
 const toolbar=$('.toolbar');if(toolbar)toolbar.insertAdjacentHTML('afterend','<div id="studio-selection" class="studio-selection" aria-live="polite">Select finished files to download a ZIP, save to Drive or recycle.</div>');
 $$('tbody tr').forEach(row=>{const cell=$('td:last-child',row),actions=cell&&($('.row',cell)||cell);if(!actions)return;const extra=$$('[data-action]',cell).filter(el=>['delete-export','assign-review','drive-one','job-retry','job-cancel'].includes(el.dataset.action));if(!extra.length)return;const details=document.createElement('details');details.className='studio-row-more';details.innerHTML='<summary>More actions</summary>';extra.forEach(el=>{if(el.dataset.action==='delete-export'){el.innerHTML=icon('trash')+'Recycle file';el.title='Move to recycle bin';}details.append(el);});actions.append(details);});
 studioUpdateSelection();
};
function studioUpdateSelection(){if(page!=='exports')return;const count=$$('.job-check:checked').length;const label=$('#studio-selection');if(label)label.textContent=count?`${count} finished file${count===1?'':'s'} selected`:'Select finished files to download a ZIP, save to Drive or recycle.';for(const action of ['zip-download','delete-selected-exports','drive-selected']){const el=$(`.toolbar [data-action="${action}"]`);if(el)el.disabled=count===0;}}
storagePage=async function(){await studioUiBase.storagePage();if(page!=='storage')return;const cards=$('#storage-content > .v3-card-grid');if(cards){const details=document.createElement('details');details.className='studio-storage-extra';details.innerHTML='<summary>Backups & incomplete uploads</summary>';cards.before(details);details.append(cards);}};
document.addEventListener('click',async event=>{
 const el=event.target.closest('[data-action]');if(!el)return;const action=el.dataset.action;
 if(action==='batch-new'||action==='batch-load-saved')studioStep=1;
 if(!action.startsWith('studio-')||!['studio-go','studio-menu','studio-find','studio-step','studio-category','studio-skip'].includes(action))return;
 event.preventDefault();try{
  if(action==='studio-go'){closeModal();await navigate(el.dataset.route);}
  if(action==='studio-menu')openModal('Where would you like to go?',`<div class="studio-mobile-menu">${[['dashboard','Home','grid'],['batch','Add watermarks','video'],['library','Files & logos','image'],['exports','Downloads','download'],['storage','Storage & cleanup','box'],['tools','More tools','grid'],['knowledge','Help & guides','help'],['settings','Settings','settings']].map(([r,t,i])=>studioGoButton(r,t,'',i)).join('')}</div>`);
  if(action==='studio-find')studioFind();
  if(action==='studio-skip')$('#studio-content')?.focus();
  if(action==='studio-step')studioSetStep(Number(el.dataset.step));
  if(action==='studio-category'){studioToolCategory=el.dataset.category;studioToolQuery='';studioToolsPage();}
 }catch(error){toast(error.message,true);}
});
document.addEventListener('input',event=>{
 if(event.target.id==='studio-find-input'){$('#studio-find-results').innerHTML=studioToolCards(studioToolMatches(event.target.value))||'<p>No matching tools. Try another word.</p>';}
 if(event.target.id==='studio-tool-search'){studioToolQuery=event.target.value;const pos=event.target.selectionStart;studioToolsPage();const input=$('#studio-tool-search');input.focus();try{input.setSelectionRange(pos,pos);}catch{}}
});
document.addEventListener('change',event=>{if(event.target.matches('.job-check,#select-all-jobs'))studioUpdateSelection();});
document.addEventListener('keydown',event=>{if(user&&(event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='k'){event.preventDefault();studioFind();}});
window.addEventListener('popstate',async()=>{
 if(!user)return;const requested=location.hash.slice(1)||'dashboard',current=studioRoute();if(requested===current)return;
 window.history.replaceState(null,'','#'+current);
 try{if(requested.startsWith('project/')){await navigate('projects',{replace:true});if(page==='projects')await openProject(requested.split('/')[1],{replace:true});}else await navigate(requested,{replace:true});}catch(error){toast(error.message,true);}
});
