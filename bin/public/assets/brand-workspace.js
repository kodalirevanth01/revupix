'use strict';

// The workspace owns the address bar, history and navigation. The branding
// document owns its editor, private media requests and keyboard shortcuts.
const brandTitles = {
  dashboard: 'Workspace', batch: 'Add watermarks', projects: 'Single-file editor',
  library: 'Files & logos', presets: 'Saved watermark styles', brands: 'Brand kits',
  exports: 'Branded exports', reviews: 'Private reviews', tasks: 'Background tasks',
  storage: 'Storage & cleanup', knowledge: 'Help & guides', tools: 'All tools',
  'premium/assets': 'Fonts & animated logos', 'premium/captions': 'Subtitles & translation',
  'premium/smart': 'Smart placement & checks', 'premium/downloads': 'Branded batch ZIPs',
  'premium/drive': 'Google Drive', 'premium/clients': 'Client review links',
  'premium/teams': 'Shared projects', 'premium/automation': 'Watch folders',
  'premium/integrations': 'Connected services', 'premium/storage': 'Recycle bin',
  'premium/performance': 'Processing settings', 'premium/notifications': 'Export activity'
};
function brandWorkspaceTitle(destination) {
  return destination.startsWith('project/') ? 'Watermark editor' : brandTitles[destination] || 'Brand tools';
}

function currentBrandFrame() {
  return document.querySelector('#main > .workspace-brand-host > .workspace-brand-frame');
}

async function allowBrandWorkspaceRoute(next, previous) {
  if (!previous.startsWith('brand/') || next === previous) return true;
  const bridge = currentBrandFrame()?.contentWindow?.workspaceBrand;
  if (!bridge || next === 'brand/' + bridge.current()) return true;
  try {
    await bridge.prepareToLeave();
    return (location.hash.slice(1) || 'home') === next;
  } catch (error) {
    if ((location.hash.slice(1) || 'home') === next) {
      history.replaceState(null, '', '#' + previous);
      toast(error.message, true);
    }
    return false;
  }
}

function renderBrandWorkspace(destination) {
  const shared = {tools:'tools', dashboard:'home', settings:'account', admin:'admin'};
  if (Object.hasOwn(shared, destination)) {
    location.replace('#' + shared[destination]);
    return;
  }
  let frame = currentBrandFrame();
  const title = brandWorkspaceTitle(destination);
  if (frame) {
    const bridge = frame.contentWindow?.workspaceBrand;
    frame.title = title;
    frame.parentElement.setAttribute('aria-label', title);
    if (bridge?.ready()) {
      // Rapid route changes are serialized inside the editor.
      return bridge.show(destination);
    }
    if (frame.dataset.destination === destination) return;
  }
  const host = document.createElement('section');
  host.className = 'workspace-brand-host';
  host.setAttribute('aria-label', title);
  frame = document.createElement('iframe');
  frame.className = 'workspace-brand-frame';
  frame.title = title;
  frame.allow = 'fullscreen';
  frame.allowFullscreen = true;
  frame.dataset.destination = destination;
  frame.addEventListener('load', () => {
    if (frame.contentDocument?.documentElement.hasAttribute('data-brand-session-expired')) location.reload();
  });
  frame.src = 'brand/?workspace=1#' + destination;
  host.append(frame);
  document.getElementById('main').replaceChildren(host);
}

function brandWorkspaceChanged(source, destination, previousHash) {
  if (currentBrandFrame()?.contentWindow !== source || location.hash !== previousHash) return;
  if (destination === 'settings') destination = 'account';
  const shared = ['tools', 'home', 'account', 'admin', 'downloads'];
  const route = shared.includes(destination) ? destination : 'brand/' + suiteBrandRoute(destination);
  if (location.hash !== '#' + route) location.hash = route;
}
