'use strict';
let suiteAuthReturn='';
function suiteBrandRoute(value=''){
 const route=String(value).replace(/^#/, '');
 return /^(?:dashboard|projects|library|presets|exports|settings|admin|brands|storage|reviews|tasks|batch|knowledge|tools|project\/\d+|premium\/(?:assets|captions|smart|downloads|drive|clients|teams|automation|integrations|storage|performance|notifications))$/.test(route)?route:'dashboard';
}
function suiteNormalizeEntry(){
 const url=new URL(location.href);
 if(url.searchParams.get('entry')==='brand'){
  const destination=suiteBrandRoute(location.hash.slice(1));url.searchParams.delete('entry');
  url.hash=destination==='settings'?'account':destination==='admin'?'admin':'brand/'+destination;
  history.replaceState(null,'',url.pathname+url.search+url.hash);
 }
 const hash=location.hash.slice(1);
 if(hash&&!['login','signup','forgot'].includes(hash)&&/^(?:home|tools|downloads|workflows|timeline|privacy|recovery|presets|team(?:\/(?:members|teams|settings))?|setup|invite\/[a-f0-9]{64}|billing|notifications|support|account|operations|admin|batch\/\d+|brand(?:\/.*)?)$/.test(hash))suiteAuthReturn=hash;
}
function suiteAfterAuth(){if(['#login','#signup'].includes(location.hash))history.replaceState(null,'','#'+(suiteAuthReturn||'home'));}
async function renderSuiteTools() {
 const requested = location.hash;
 const {features} = await api('catalog');
 if (location.hash !== requested) return;
 const visible = features.filter(feature => feature.group !== 'Administration' || state.user.role === 'admin');
 const categoryIcon = {'Remove & repair':'home','Add & design':'brand','Deliver & collaborate':'team','Manage & connect':'workflows','Administration':'ops'};
 const shortcuts = [
  ['home','home','Clean & restore','Start with an image or video','01'],
  ['brand/batch','brand','Add your identity','Apply logos across a video batch','02'],
  ['team','team','Create together','Set up your organization and teams','03'],
 ].map(([route,icon,title,description,number]) => `<a class="rx-tool-shortcut" href="#${route}"><span class="rx-tool-step">${number}</span><span class="rx-feature-icon">${studioIcon(icon)}</span><h2>${title}</h2><p>${description}</p><span class="rx-text-link">Open workspace ↗</span></a>`).join('');
 $('#main').innerHTML = heading('Your creative toolkit','Everything for finishing, branding and delivering your work.') +
  `<div class="tool-directory rx-tools"><div class="rx-tool-shortcuts">${shortcuts}</div><div class="rx-tools-heading"><div><span class="rx-eyebrow">Explore the studio</span><h2>Find the right tool</h2></div><label class="tool-search">Search all tools<input type="search" id="tool-search" placeholder="Try captions, logos, teams or ZIP" autocomplete="off"></label></div><div class="tool-filters" role="group" aria-label="Filter tools">${['All',...new Set(visible.map(feature=>feature.group))].map(group=>`<button data-tool-group="${esc(group)}" aria-pressed="${group==='All'}">${esc(group)}</button>`).join('')}</div><p id="tool-count" class="note" role="status"></p><div class="tool-grid" id="tool-grid"></div></div>`;
 let group='All';
 const paint=()=>{
  const query=$('#tool-search').value.trim().toLowerCase();
  const list=visible.filter(feature=>(group==='All'||feature.group===group)&&`${feature.title} ${feature.description} ${feature.group}`.toLowerCase().includes(query));
  $('#tool-count').textContent=list.length+' tool'+(list.length===1?'':'s')+(group==='All'?' across your workspace':' in '+group.toLowerCase());
  $('#tool-grid').innerHTML=list.map(feature=>`<a class="tool-card rx-tool-card" href="${esc(feature.route)}"><div class="rx-tool-meta"><span class="rx-feature-icon">${studioIcon(categoryIcon[feature.group]||'tools')}</span><span>${esc(feature.group)}</span><b aria-hidden="true">↗</b></div><h2>${esc(feature.title)}</h2><p>${esc(feature.description)}</p><small>${esc(feature.availability)}</small></a>`).join('')||'<div class="rx-empty"><h2>No matching tools</h2><p>Try a different word or choose All.</p></div>';
 };
 on('#tool-search','input',paint);
 $$('[data-tool-group]').forEach(button=>button.onclick=()=>{group=button.dataset.toolGroup;$$('[data-tool-group]').forEach(item=>item.setAttribute('aria-pressed',String(item===button)));paint();});
 paint();
}
async function renderSuiteOverview(){
 const host=document.getElementById('suite-overview');if(!host)return;
 try{const data=await api('suite.state');if(!host.isConnected)return;host.innerHTML=`<a class="suite-workspace-card" href="#brand/projects"><span>ADD YOUR WATERMARK</span><strong>${data.brand_projects} saved projects</strong><p>Brand a single image or video with logos, text and QR.</p></a><a class="suite-workspace-card" href="#brand/batch"><span>WATERMARK VIDEO BATCHES</span><strong>One style. Multiple videos.</strong><p>Reuse portrait, landscape and square layouts.</p></a><a class="suite-workspace-card" href="#tools"><span>YOUR COMPLETE TOOLKIT</span><strong>Captions, reviews & more</strong><p>Find every feature in one searchable directory.</p></a>`;}catch{host.innerHTML='<a class="button" href="#brand/projects">Add your watermark</a>';}
}
document.addEventListener('click',event=>{
  const button=event.target.closest('[data-brand-result]');if(!button)return;
  event.preventDefault();button.disabled=true;button.textContent='Preparing editor…';
  act(async()=>{
    try {
      const result=await api('suite.transfer',{id:Number(button.dataset.brandResult)});
      const project=new URL(result.url,location.href).hash.slice(1);
      if(!/^project\/\d+$/.test(project))throw new Error('The editor could not open this project.');
      navigate('brand/'+project);
    } finally {
      button.disabled=false;
      button.textContent='Add your watermark';
    }
  });
});
