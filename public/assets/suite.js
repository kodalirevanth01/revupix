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
 if(hash&&!['login','signup','forgot'].includes(hash)&&/^(?:home|tools|downloads|workflows|timeline|privacy|recovery|presets|team|billing|notifications|support|account|operations|admin|batch\/\d+|brand(?:\/.*)?)$/.test(hash))suiteAuthReturn=hash;
}
function suiteAfterAuth(){if(['#login','#signup'].includes(location.hash))history.replaceState(null,'','#'+(suiteAuthReturn||'home'));}
async function renderSuiteTools(){
 const {features}=await api('catalog');const visible=features.filter(f=>f.group!=='Administration'||state.user.role==='admin');
 $('#main').innerHTML=heading('All tools','Remove watermarks, repair supported video issues, add your own branding and deliver your work.')+`<div class="tool-directory"><label class="tool-search">Find a feature<input type="search" id="tool-search" placeholder="Try captions, logos, repairs or ZIP" autocomplete="off"></label><div class="tool-filters" role="group" aria-label="Filter tools">${['All',...new Set(visible.map(f=>f.group))].map(g=>`<button data-tool-group="${esc(g)}" aria-pressed="${g==='All'}">${esc(g)}</button>`).join('')}</div><p id="tool-count" class="note" role="status"></p><div class="tool-grid" id="tool-grid"></div></div>`;
 let group='All';const paint=()=>{const q=$('#tool-search').value.trim().toLowerCase();const list=visible.filter(f=>(group==='All'||f.group===group)&&`${f.title} ${f.description} ${f.group}`.toLowerCase().includes(q));$('#tool-count').textContent=list.length+' tool'+(list.length===1?'':'s');$('#tool-grid').innerHTML=list.map(f=>`<a class="tool-card" href="${esc(f.route)}"><span>${esc(f.group)}</span><h2>${esc(f.title)}</h2><p>${esc(f.description)}</p><small>${esc(f.availability)}</small></a>`).join('')||'<div class="empty"><h2>No matching tools</h2><p>Try a different word or choose All.</p></div>';};
 on('#tool-search','input',paint);$$('[data-tool-group]').forEach(b=>b.onclick=()=>{group=b.dataset.toolGroup;$$('[data-tool-group]').forEach(x=>x.setAttribute('aria-pressed',String(x===b)));paint();});paint();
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
