'use strict';
// Studio v2: readable branding, export profiles, short previews, and output review.
const v2Base={properties:renderProperties,canvas:renderCanvas,editor:renderEditor,exports:exportsPage,library,exportDialog,jobStatus};
let studioCanvasObserver=null;
const settingValue=(l,k,fallback)=>l[k]??fallback;
const v2Field=(key,label,value,suffix,min,max,step,disabled=false)=>`<div class="field"><label for="v2-${key}">${label}</label><div class="input-suffix"><input id="v2-${key}" data-v2prop="${key}" type="number" min="${min}" max="${max}" step="${step}" value="${value}" ${disabled?'disabled':''}><span>${suffix}</span></div></div>`;
renderProperties=function(){
    v2Base.properties();const l=currentLayer(),panel=$('#properties');if(!l||!panel)return;
    const plate=settingValue(l,'plate','none');
    const appearance=`<section class="v2-appearance"><div class="editor-divider"></div><div class="editor-label">LOGO CONTRAST <span>Readable on every scene</span></div><div class="field"><label for="v2-plate">Background panel</label><select id="v2-plate" data-v2prop="plate" ${l.locked?'disabled':''}>${[['none','None · transparent'],['white','White panel'],['black','Black panel']].map(([v,n])=>`<option value="${v}" ${plate===v?'selected':''}>${n}</option>`).join('')}</select></div><div class="field-pair">${v2Field('plate_opacity','Panel opacity',Math.round(settingValue(l,'plate_opacity',.92)*100),'%',0,100,1,l.locked||plate==='none')}${v2Field('padding','Panel padding',Math.round(settingValue(l,'padding',.025)*1000)/10,'%',0,15,.5,l.locked||plate==='none')}</div><p class="editor-help" style="margin-top:-5px">Keep dark lettering readable with a light panel. Your original logo stays unchanged.</p></section>`;
    $('.editor-divider',panel)?.insertAdjacentHTML('beforebegin',appearance);
    if(asset(editor.asset_id)?.kind==='video')$('.layer-actions',panel)?.insertAdjacentHTML('beforebegin',`<section class="v2-fades"><div class="editor-label">GENTLE TRANSITIONS <span>Seconds</span></div><div class="field-pair">${v2Field('fade_in','Fade in',settingValue(l,'fade_in',0),'s',0,10,.1,l.locked)}${v2Field('fade_out','Fade out',settingValue(l,'fade_out',0),'s',0,10,.1,l.locked)}</div><div class="editor-divider"></div></section>`);
};
renderCanvas=function(){
    v2Base.canvas();if(!editor)return;const source=asset(editor.asset_id);
    $$('.watermark').forEach(el=>{
        const l=editor.layers[Number(el.dataset.layer)],logo=asset(l.asset_id);if(!logo)return;
        const w=l.width*source.width,h=w*logo.height/logo.width,plate=settingValue(l,'plate','none'),p=plate==='none'?0:w*settingValue(l,'padding',.025),ow=w+2*p,oh=h+2*p;
        el.style.width=ow/source.width*100+'%';el.style.height=oh/source.height*100+'%';
        const handles=$$('.handle,.rotation-handle',el).map(h=>h.outerHTML).join('');
        const rgb=plate==='white'?'255,255,255':'0,0,0';
        el.innerHTML=`<div class="mark-visual" style="opacity:${l.opacity}">${plate!=='none'?`<div class="mark-plate" style="background:rgba(${rgb},${settingValue(l,'plate_opacity',.92)})"></div>`:''}<img src="${file(l.asset_id)}" alt="${esc(l.name)}" draggable="false" style="position:absolute;left:${p/ow*100}%;top:${p/oh*100}%;width:${w/ow*100}%;height:${h/oh*100}%"></div>${handles}`;
    });updateTiming($('#source-video')?.currentTime||0);
};
updateTiming=function(time){
    if(!editor)return;const source=asset(editor.asset_id),video=source?.kind==='video';
    $$('.watermark').forEach(el=>{const l=editor.layers[Number(el.dataset.layer)];let multiplier=1;
        if(video){const end=l.end||Number(source.duration),span=Math.max(0,end-l.start),fi=Math.min(settingValue(l,'fade_in',0),span/2),fo=Math.min(settingValue(l,'fade_out',0),span/2);if(fi>0)multiplier=Math.min(multiplier,Math.max(0,(time-l.start)/fi));if(fo>0)multiplier=Math.min(multiplier,Math.max(0,(end-time)/fo));el.style.display=l.visible&&time>=l.start&&time<=end?'block':'none';}
        else el.style.display=l.visible?'block':'none';const visual=$('.mark-visual',el);if(visual)visual.style.opacity=l.opacity*multiplier;
    });
};
renderEditor=function(){
    v2Base.editor();const source=asset(editor.asset_id);if(!source)return;
    const controls=$('.editor-bar>.row:last-child');
    if(source.kind==='video')$('[data-action="export-dialog"]',controls).insertAdjacentHTML('beforebegin',button('preview-dialog','Preview 5s','play','small'));
    $('.canvas-tools>.row:last-child')?.insertAdjacentHTML('afterbegin',button('media-info','','info','',`data-id="${source.id}" title="Source media details" aria-label="Source media details"`));
    if(studioCanvasObserver)studioCanvasObserver.disconnect();
    const zone=$('.canvas-zone'),stage=$('#canvas');const fit=()=>{if(!stage.isConnected)return;if(matchMedia('(min-width:761px)').matches){const style=getComputedStyle(zone),paddingX=parseFloat(style.paddingLeft)+parseFloat(style.paddingRight),paddingY=parseFloat(style.paddingTop)+parseFloat(style.paddingBottom);stage.style.maxWidth='100%';stage.style.width=Math.max(1,Math.min(zone.clientWidth-paddingX,(zone.clientHeight-paddingY)*source.width/source.height))+'px';}else{stage.style.width='100%';stage.style.maxWidth=`min(100%,calc(58vh * ${source.width}/${source.height}))`;}};studioCanvasObserver=new ResizeObserver(fit);studioCanvasObserver.observe(zone);fit();
    const video=$('#source-video');if(video){video.poster=file(source.id,true);video.addEventListener('error',()=>toast('Your browser cannot preview this codec. FFmpeg can still export it; try a short preview.',true),{once:true});
        if(video.requestVideoFrameCallback){const tick=()=>{if(!video.isConnected)return;updateTiming(video.currentTime);video.requestVideoFrameCallback(tick);};video.requestVideoFrameCallback(tick);}
    }
};
document.addEventListener('focusin',e=>{if(e.target.dataset.v2prop&&editor)snapshot();});
document.addEventListener('input',e=>{
    const key=e.target.dataset.v2prop,l=currentLayer();if(!key||!l||l.locked)return;
    if(key==='plate'){l.plate=e.target.value;}else{if(e.target.value==='')return;let value=Number(e.target.value);if(!Number.isFinite(value))return;value=Math.min(Number(e.target.max),Math.max(Number(e.target.min),value));l[key]=['padding','plate_opacity'].includes(key)?value/100:value;}
    markDirty();renderCanvas();if(key==='plate')renderProperties();
});
function exportSettingsMarkup(){return `<div class="export-settings"><div class="field"><label for="export-profile">MP4 picture quality</label><select id="export-profile"><option value="compact">Compact · smaller file</option><option value="high" selected>High · recommended</option><option value="maximum">Maximum · larger file</option></select></div><div class="field"><label for="export-audio">Audio</label><select id="export-audio"><option value="preserve" selected>Preserve original audio when compatible</option><option value="encode">Encode AAC · 320 kbps</option><option value="mute">Silent video · remove audio</option></select></div><p class="editor-help">Original audio is copied without re-encoding when the output container supports it. Other audio is converted to AAC.</p></div>`;}
exportDialog=function(batch=false){
    v2Base.exportDialog(batch);if(asset(editor.asset_id)?.kind!=='video'&&!batch)return;
    const cards=$$('.mode-card',modal);cards[0].querySelector('small').innerHTML='Images: lossless PNG. Videos: MP4 / H.264.<br>Choose the picture quality and audio mode below.';cards[1].querySelector('small').innerHTML='Images: lossless PNG. Videos: MKV / FFV1.<br>Lossless encoded frames. Larger files.';
    cards[1].insertAdjacentHTML('afterend',exportSettingsMarkup());
};
queueExport=async function(batch){
    const ids=batch?$$('.batch-check:checked').map(i=>Number(i.value)):[Number(editor.asset_id)];if(!ids.length){toast('Choose at least one source file.',true);return;}
    const mode=$('input[name=export-mode]:checked',modal).value,options={profile:$('#export-profile')?.value||'high',audio:$('#export-audio')?.value||'preserve'};
    await saveProject();const r=await api('export',{project_id:editor.id,mode,asset_ids:ids,options});closeModal();toast(`${r.ids.length} export${r.ids.length===1?'':'s'} added to the queue.`);await navigate('exports');
};
function previewDialog(){const source=asset(editor.asset_id);if(source.kind!=='video')return;const start=Math.min($('#source-video')?.currentTime||0,Math.max(0,source.duration-.04));openModal('Try a short preview',`<p>Render up to five seconds before exporting the full video. Watermark timing and fades use the original video timeline.</p><div class="field"><label for="preview-start">Start at (seconds)</label><input id="preview-start" type="number" min="0" max="${Math.max(0,source.duration-.04)}" step=".1" value="${start.toFixed(1)}"></div>${exportSettingsMarkup()}`,button('close','Cancel',null)+button('queue-preview','Render preview','play','primary'));}
function detailsRows(metadata,source){const m=metadata||{};return `<div class="system-row"><span>Dimensions</span><strong>${source.width} × ${source.height}</strong></div>${source.duration?`<div class="system-row"><span>Duration / frame rate</span><strong>${Number(source.duration).toFixed(2)}s · ${m.fps||'—'} fps</strong></div>`:''}<div class="system-row"><span>Video / image codec</span><strong>${esc((m.codec||'Unknown').toUpperCase())}</strong></div><div class="system-row"><span>Audio</span><strong>${m.audio?.length?m.audio.map(a=>`${esc(a.codec.toUpperCase())} · ${a.channels} ch · ${a.sample_rate/1000} kHz${a.bit_rate?' · '+Math.round(a.bit_rate/1000)+' kbps':''}`).join('<br>'):'No audio stream'}</strong></div>`;}
async function inspectMedia(id){const a=asset(id);if(!a)return;const r=await api('asset.inspect',{id});a.metadata=r.metadata;openModal('Media details',`<h3>${esc(a.name)}</h3><div class="media-details">${detailsRows(r.metadata,r)}<div class="system-row"><span>Original file size</span><strong>${fmtBytes(a.bytes)}</strong></div></div>${a.kind==='logo'?'<p style="margin-top:18px">Logos are prepared as transparent PNGs for consistent playback and rendering. Download original returns your uploaded file.</p>':''}<a class="download-button" href="file.php?id=${a.id}&download=1">${icon('download')} Download original</a>`);}
library=function(){v2Base.library();$$('.library-card').forEach(card=>{const id=$('[data-action=asset-delete]',card)?.dataset.id;if(id)$('.project-info',card).insertAdjacentHTML('beforeend',button('media-info','Details','info','ghost small',`data-id="${id}" style="margin-top:9px"`));});};
jobStatus=function(j){return v2Base.jobStatus(j)+(j.status==='processing'&&j.eta_seconds!=null?`<small class="eta">About ${seconds(j.eta_seconds)} remaining</small>`:'');};
exportsPage=function(){
    const onlyPreviews=filter==='previews',jobs=data.jobs;if(onlyPreviews){data.jobs=jobs.filter(j=>j.options?.preview);filter='all';}v2Base.exports();if(onlyPreviews){data.jobs=jobs;filter='previews';$$('.tabs button').forEach(b=>b.classList.remove('active'));}
    $('.tabs')?.insertAdjacentHTML('beforeend',button('filter','Previews',null,onlyPreviews?'active':'','data-filter="previews"'));
    $$('a.download-link').forEach(link=>{const id=Number(new URL(link.href).searchParams.get('id'));const j=data.jobs.find(j=>Number(j.id)===id);if(j){const summary=link.closest('tr')?.querySelector('.file-cell small');if(summary){const profile=j.mode==='lossless'?'Lossless':({compact:'Compact',high:'High quality',maximum:'Maximum quality'}[j.options?.profile||'high']);summary.textContent=profile+' · attempt '+j.attempts;}}link.insertAdjacentHTML('beforebegin',button('review-job','Review','play','small',`data-id="${id}"`));if(j?.options?.preview){const cell=link.closest('tr')?.querySelector('.file-cell>div');cell?.insertAdjacentHTML('beforeend',`<span class="pill purple" style="margin-top:6px">${Number(j.options.preview_duration||5).toFixed(1)}s PREVIEW</span>`);}});
};
function reviewJob(id){
    const job=data.jobs.find(j=>Number(j.id)===id);if(!job||job.status!=='completed')return;const source=asset(job.asset_id),isVideo=source.kind==='video',canPlay=isVideo&&job.mode!=='lossless',details=job.output_metadata,url=`file.php?type=export&id=${job.id}`;
    const media=canPlay?`<video id="review-player" class="review-media" src="${url}" controls playsinline preload="metadata" poster="${file(source.id,true)}"></video>`:isVideo?'<div class="notice">This lossless MKV uses FFV1. Download it and review it in a compatible desktop player.</div>':`<img id="review-image" class="review-media" src="${url}" alt="Watermarked output">`;
    openModal(job.options?.preview?'Review your preview':'Review your export',`<div class="row between" style="margin-bottom:15px"><h3>${esc(job.name)}</h3>${details?.verified?'<span class="pill">Verified output</span>':''}</div>${media}<div class="row between" style="margin:15px 0"><span id="review-view-label" class="pill purple">WATERMARKED OUTPUT</span>${canPlay||!isVideo?button('review-compare','Compare original','eye','small'):''}</div><div class="media-details">${details?detailsRows(details.metadata,details):'<p class="muted">Metadata is available for new exports.</p>'}<div class="system-row"><span>File size / render time</span><strong>${fmtBytes(job.output_bytes)}${details?.render_seconds!=null?' · '+details.render_seconds+'s':''}</strong></div></div><a class="download-button" href="${url}&download=1">${icon('download')} Download ${job.options?.preview?'preview':'finished file'}</a>`);
    modal.classList.add('review-dialog');modal._review={job,original:false};
}
modal.addEventListener('close',()=>{const player=$('#review-player');if(player)player.pause();modal.classList.remove('review-dialog');modal._review=null;});
document.addEventListener('click',async e=>{const el=e.target.closest('[data-action]');if(!el)return;try{
    if(el.dataset.action==='preview-dialog')previewDialog();
    if(el.dataset.action==='queue-preview'){el.disabled=true;try{const start=Number($('#preview-start').value);if(!Number.isFinite(start)||start<0||start>=asset(editor.asset_id).duration)throw new Error('Choose a start time within the video.');const options={preview:true,preview_start:start,profile:$('#export-profile').value,audio:$('#export-audio').value};await saveProject();await api('export',{project_id:editor.id,mode:'quality',options});closeModal();toast('Preview queued. Open Review when it completes.');await navigate('exports');}finally{el.disabled=false;}}
    if(el.dataset.action==='media-info')await inspectMedia(Number(el.dataset.id));
    if(el.dataset.action==='review-job')reviewJob(Number(el.dataset.id));
    if(el.dataset.action==='review-compare'){const r=modal._review;if(!r)return;const player=$('#review-player'),time=player?.currentTime||0,wasPlaying=player&&!player.paused,offset=r.job.options?.preview_start||0;const targetTime=r.original?Math.max(0,time-offset):time+offset;r.original=!r.original;const url=r.original?file(r.job.asset_id):`file.php?type=export&id=${r.job.id}`;if(player){player.pause();player.src=url;player.addEventListener('loadedmetadata',()=>{player.currentTime=Math.min(targetTime,Math.max(0,player.duration-.01));if(wasPlaying)player.play().catch(()=>{});},{once:true});}else $('#review-image').src=url;$('#review-view-label').textContent=r.original?'ORIGINAL SOURCE':'WATERMARKED OUTPUT';el.innerHTML=icon('eye')+(r.original?'Show watermark':'Compare original');}
}catch(error){toast(error.message,true);}});
