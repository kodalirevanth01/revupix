const colorLabels = {
  background:'Background', surface:'Raised surfaces', text:'Main text',
  primary:'Primary action', secondary:'Secondary accent', accent:'Highlight'
};
const fontLabels = {body:'Body text', heading:'Headings', accent:'Accent lettering'};
const logoLabels = {website:'Website logo', studio:'Studio logo', icon:'Browser icon'};
const photoLabels = {demo:'Website demo and studio cover', social:'Social sharing image'};
const imageLabels = {...logoLabels,...photoLabels};
const html = value => String(value ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
const all = (root,selector) => [...root.querySelectorAll(selector)];

function logoFields(urls,labels) {
  return Object.entries(labels).map(([key,label]) => `
    <div class="be-logo">
      <div class="be-logo-image"><img data-logo-preview="${key}" src="${html(urls[key])}" alt="${label} preview"></div>
      <label>${label}<input type="file" name="logo_${key}" accept="image/png,image/jpeg,image/webp"></label>
      <button type="button" class="be-text-button" data-default-logo="${key}">Use default image</button>
    </div>`).join('');
}

function copyGroups(model) {
  const groups = new Map();
  for (const [key, field] of Object.entries(model.fields)) {
    if (!groups.has(field.group)) groups.set(field.group,[]);
    const attrs = `name="copy_${html(key)}" maxlength="${field.max ?? (field.multiline ? 2000 : 300)}" ${field.optional ? '' : 'required'}`;
    const value = html(model.brand.copy[key]);
    groups.get(field.group).push(`<label data-copy-row>${html(field.label)}
      ${field.multiline ? `<textarea rows="3" ${attrs}>${value}</textarea>` : `<input ${attrs} value="${value}">`}
      ${field.hint ? `<small>${html(field.hint)}</small>` : ''}
    </label>`);
  }
  return [...groups.entries()].map(([title,rows]) => `<details class="be-copy-group">
    <summary>${html(title)} <span>${rows.length} fields</span></summary><div class="be-fields">${rows.join('')}</div></details>`).join('');
}

function logoData(file) {
  return new Promise((resolve,reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(reader.result);
    reader.onerror = () => reject(new Error('The selected image could not be opened.'));
    reader.readAsDataURL(file);
  });
}

export function renderBrandEditor(target,model,api) {
  if (!document.querySelector('link[data-brand-editor]')) {
    const stylesheet = document.createElement('link');
    stylesheet.rel='stylesheet'; stylesheet.href=new URL('./brand-editor.css?v=8.6.0',import.meta.url);
    stylesheet.dataset.brandEditor=''; document.head.append(stylesheet);
  }
  const brand=model.brand;
  const colors=Object.entries(colorLabels).map(([key,label])=>`<div class="be-swatch"><label for="be-color-${key}">${label}</label>
    <span><input id="be-color-${key}" type="color" name="color_${key}" value="${html(brand.colors[key])}">
    <input name="hex_${key}" aria-label="${label} hex value" maxlength="7" pattern="#[a-fA-F0-9]{6}" value="${html(brand.colors[key])}" required></span></div>`).join('');
  const fonts=Object.entries(fontLabels).map(([key,label])=>`<label>${label}<select name="font_${key}">
    ${Object.entries(model.fontChoices).map(([id,name])=>`<option value="${html(id)}" ${id === brand.fonts[key] ? 'selected' : ''}>${html(name)}</option>`).join('')}</select></label>`).join('');
  target.innerHTML=`<form class="brand-editor" id="brand-editor">
    <div class="be-header"><div><h2>Brand &amp; website</h2><p>Publish your identity and website copy across the public site and studio.</p></div>
      <a class="button" href="index.php" target="_blank" rel="noopener">View website ↗</a></div>
    <section class="be-section"><h3>Identity</h3>
      <div class="be-identity"><label>Product name<input name="brand_name" maxlength="64" required value="${html(brand.name)}"></label>
      <div class="be-proof" aria-label="Brand preview"><img data-proof-logo alt=""><div><strong data-proof-name></strong><em>By Revuteck</em></div></div></div>
      <div class="be-logos">${logoFields(model.logoUrls,logoLabels)}</div><p class="be-note">Use PNG, JPEG or WebP up to 1 MiB each. A transparent PNG preserves the shape of your logo.</p></section>
    <section class="be-section"><h3>Colors &amp; type</h3><div class="be-swatches">${colors}</div>
      <div class="be-fonts">${fonts}</div>
      <div class="be-type-proof"><strong data-font-sample="heading">Heading</strong><span data-font-sample="body">Body text</span><em data-font-sample="accent">Accent lettering</em></div>
    </section>
    <section class="be-section"><h3>Website images</h3><div class="be-logos be-photo-list">${logoFields(model.logoUrls,photoLabels)}</div>
      <p class="be-note">Choose PNG, JPEG or WebP up to 2 MiB each. For social sharing, use a landscape image around 1200 × 630 pixels.</p></section>
    <section class="be-section"><h3>Website content</h3>
      <label class="be-search">Find website text<input type="search" name="copy_filter" placeholder="Search labels, sections or current copy"></label>
      ${copyGroups(model)}<p data-empty-search hidden>No matching fields.</p></section>
    <div class="be-publish">
      <button type="button" data-kit-reset>Restore Revupix defaults</button>
      <span class="be-message" role="status" aria-live="polite"></span>
      <button class="primary" type="submit">Publish changes</button>
    </div>
  </form>`;
  target.removeAttribute('aria-busy');
  const form=target.querySelector('form');
  const message=form.querySelector('.be-message');
  const uploads={};
  const logoVersions={};
  let pendingUploads=0;
  const fontStacks={archivo:'Archivo, sans-serif',allura:'Allura, cursive',system:'system-ui, sans-serif',arial:'Arial, sans-serif',georgia:'Georgia, serif',mono:'ui-monospace, monospace'};
  const proof=form.querySelector('.be-proof');
  function showDraft() {
    proof.style.backgroundColor=form.elements.color_background.value;
    proof.style.color=form.elements.color_text.value;
    proof.style.borderColor=form.elements.color_secondary.value;
    proof.querySelector('strong').style.fontFamily=fontStacks[form.elements.font_heading.value];
    proof.querySelector('em').style.fontFamily=fontStacks[form.elements.font_accent.value];
    proof.querySelector('[data-proof-name]').textContent=form.elements.brand_name.value;
    proof.querySelector('img').src=form.querySelector('[data-logo-preview="website"]').src;
    const sample=form.querySelector('.be-type-proof');
    sample.style.backgroundColor=form.elements.color_surface.value; sample.style.color=form.elements.color_text.value;
    for (const el of all(sample,'[data-font-sample]')) el.style.fontFamily=fontStacks[form.elements['font_'+el.dataset.fontSample].value];

  }
  showDraft();
  form.addEventListener('input',event=>{
    const control=event.target;
    if (control.name?.startsWith('hex_') && /^#[a-fA-F0-9]{6}$/.test(control.value)) {
      form.elements['color_'+control.name.slice(4)].value=control.value;
    }
    if (control.type==='color') form.elements['hex_'+control.name.slice(6)].value=control.value.toUpperCase();
    showDraft();
  });
  form.addEventListener('invalid',event=>{
    const row=event.target.closest('[data-copy-row]');
    if (row?.hidden) {form.elements.copy_filter.value='';filterFields();}
    const group=event.target.closest('details');if(group)group.open=true;
  },true);
  function filterFields() {
    const needle=form.elements.copy_filter.value.trim().toLocaleLowerCase();
    let visible=0;
    for (const group of all(form,'.be-copy-group')) {
      let shown=0; const section=group.querySelector('summary').textContent;
      if (!('wasOpen' in group.dataset) && needle) group.dataset.wasOpen=String(group.open);
      for (const row of all(group,'[data-copy-row]')) {
        const input=row.querySelector('input,textarea');
        row.hidden=!!needle && !(section+' '+row.textContent+' '+input.value).toLocaleLowerCase().includes(needle);
        if (!row.hidden) shown++;
      }
      group.hidden=!shown;
      if (needle) group.open=shown>0;
      else if ('wasOpen' in group.dataset) {group.open=group.dataset.wasOpen==='true';delete group.dataset.wasOpen;}
      visible+=shown;
    }
    form.querySelector('[data-empty-search]').hidden=visible>0;
  }
  form.elements.copy_filter.addEventListener('input',filterFields);
  const setMessage = text => {message.textContent=text;};
  try {
    if (sessionStorage.getItem('revupix.publishedBrand') === brand.revision) {
      sessionStorage.removeItem('revupix.publishedBrand');
      setMessage('Published to your website and studio.');
    }
  } catch {}
  for (const slot of Object.keys(imageLabels)) {
    const input=form.elements['logo_'+slot];
    const img=form.querySelector('[data-logo-preview="'+slot+'"]');
    form.querySelector('[data-default-logo="'+slot+'"]').onclick=()=>{
      logoVersions[slot]=(logoVersions[slot] || 0)+1;
      uploads[slot]=null; input.value=''; img.src=model.defaults.logos[slot];showDraft();setMessage('Kit image selected. Publish to apply it.');
    };
    input.onchange=async()=>{
      const file=input.files[0]; if(!file)return;
      const version=logoVersions[slot]=(logoVersions[slot] || 0)+1;
      pendingUploads++;
      try {
        const limit=slot in photoLabels ? 2 : 1;
        if (!['image/png','image/jpeg','image/webp'].includes(file.type) || file.size>limit*1048576) throw new Error('Choose a PNG, JPEG or WebP up to '+limit+' MiB.');
        const data=await logoData(file);
        const decoded=new Image();decoded.src=data;await decoded.decode();
        const maxPixels=slot in photoLabels ? 12 : 4;
        if (Math.max(decoded.naturalWidth,decoded.naturalHeight)>4096 || decoded.naturalWidth*decoded.naturalHeight>maxPixels*1048576) throw new Error('The image exceeds 4096 pixels per side or '+maxPixels+' megapixels.');
        if (version !== logoVersions[slot]) return;
        uploads[slot]=data;img.src=data;showDraft();setMessage('New image selected. Publish to apply it.');
      } catch (error) {
        if (version === logoVersions[slot]) {input.value='';setMessage(error.message);}
      } finally {pendingUploads--;}
    };
  }
  let saving=false;
  async function publish(reset=false) {
    if (saving) return;
    if (pendingUploads) {setMessage('Please wait for the selected image to load.');return;}
    saving=true;
    const changes={revision:brand.revision};
    if (reset) changes.reset=true;
    else {
      changes.name=form.elements.brand_name.value;
      changes.colors={}; changes.fonts={}; changes.copy={}; changes.logos=uploads;
      for (const key of Object.keys(colorLabels)) changes.colors[key]=form.elements['color_'+key].value;
      for (const key of Object.keys(fontLabels)) changes.fonts[key]=form.elements['font_'+key].value;
      for (const key of Object.keys(model.fields)) {
        const value=form.elements['copy_'+key].value;
        if (value !== brand.copy[key]) changes.copy[key]=value;
      }
    }
    const buttons=all(form,'button'); for(const el of buttons) el.disabled=true;
    setMessage('Publishing…');
    try {
      const saved=await api('admin.brand.save',changes);
      try { sessionStorage.setItem('revupix.publishedBrand',saved.brand.revision); } catch {}
      location.reload();
    }
    catch(error){setMessage(error.message);for (const el of buttons)el.disabled=false;saving=false;}
  }
  form.onsubmit=event=>{event.preventDefault();void publish();};
  form.querySelector('[data-kit-reset]').onclick=()=>{
    if(window.confirm('Restore the Revupix name, colors, fonts, kit logos, website images and all default website copy? This replaces the published brand and discards edits in this form.'))void publish(true);
  };
}

