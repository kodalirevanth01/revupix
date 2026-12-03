'use strict';

// Branding tools run in their own document so their media and editor APIs keep
// their original base URL. Only the outer studio creates history entries.
(() => {
  if (window === window.parent) {
    location.replace('../app.php?entry=brand' + location.hash);
    return;
  }
  const navigateTool = navigate;
  const openSavedProject = openProject;
  // A saved link can outlive a project. Keep its address and give the user a
  // route to their remaining projects even when the original was removed.
  const missingProject = () => {
    const hash = location.hash.slice(1);
    return /^project\/\d+$/.test(hash) && !data.projects.some(project => Number(project.id) === Number(hash.slice(8)));
  };
  const activeRoute = () => missingProject() ? location.hash.slice(1) : studioRoute();
  const publish = (route, previousHash) => parent.brandWorkspaceChanged(window, route, previousHash);
  const workspaceDestinations = {dashboard:'home', tools:'tools', settings:'account', admin:'admin', 'cleaned-results':'downloads'};
  let requests = Promise.resolve();
  let renderedRoute = null;
  let renderedStep = null;

  // The editor rebuilds its markup when jobs update. Only a real navigation
  // or explicit step change should replay the corresponding animation.
  function motionClass() {
    const destination = activeRoute();
    const step = destination === 'batch' ? studioStep : null;
    let motion = '';
    if (destination !== renderedRoute) motion = ' brand-tool-enter';
    else if (step !== renderedStep) motion = step > renderedStep ? ' brand-step-forward' : ' brand-step-back';
    renderedRoute = destination;
    renderedStep = step;
    return motion;
  }

  async function prepareToLeave() {
    if (busy || batchApplying) throw new Error('Please finish the upload or export submission before leaving.');
    if (modal.open) throw new Error('Finish or close the editor dialog before leaving.');
    if (dirty && editor) await saveProject();
    if (batchDirty && batchWorkspace) await batchSave();
    if (dirty || batchDirty) throw new Error('Save your latest changes before leaving this editor.');
  }

  async function show(destination) {
    requests = requests.catch(() => {}).then(async () => {
      if (parent.location.hash !== '#brand/' + destination || activeRoute() === destination) return;
      if (destination.startsWith('project/')) {
        await refresh();
        const id = Number(destination.slice(8));
        if (data.projects.some(project => Number(project.id) === id)) {
          await openSavedProject(id, {replace:true});
        } else {
          window.history.replaceState(null, '', '#' + destination);
          page = 'projects';
          shell('');
        }
      } else {
        await navigateTool(destination, {replace:true});
      }
    });
    return requests;
  }

  window.workspaceBrand = {
    current:activeRoute,
    ready:() => Boolean(user && document.getElementById('studio-content')),
    prepareToLeave,
    show
  };

  navigate = async function(destination, options = {}) {
    const previousHash = parent.location.hash;
    if (Object.hasOwn(workspaceDestinations, destination)) {
      await prepareToLeave();
      publish(workspaceDestinations[destination], previousHash);
      return;
    }
    await navigateTool(destination, {...options, replace:true});
    const current = activeRoute();
    if (location.hash !== '#' + current) window.history.replaceState(null, '', '#' + current);
    publish(current, previousHash);
  };

  openProject = async function(id, options = {}) {
    const previousHash = parent.location.hash;
    await openSavedProject(id, {...options, replace:true});
    publish(activeRoute(), previousHash);
  };
  auth = () => parent.location.reload();
  footer = () => '';

  // Local menus are contextual tabs. Account, search and global navigation live
  // in the parent document, including on a phone.
  shell = function(content) {
    const transition = motionClass();
    if (missingProject()) {
      app.innerHTML = '<div class="studio-simple brand-surface"><main class="main' + transition + '" id="studio-content">' +
        heading('Project unavailable', 'This project is no longer available in your workspace.') +
        studioGoButton('projects','View saved projects','primary','folder') + '</main></div>';
      return;
    }
    let tabs = studioPageTabs();
    if (studioGroup() === 'exports') {
      tabs = '<nav class="studio-page-tabs" aria-label="Result type">' +
        [['cleaned-results','Cleaned results'],['exports','Branded exports'],['premium/downloads','Branded ZIPs'],['premium/drive','Google Drive']].map(([route,label]) =>
          '<button type="button" data-action="studio-go" data-route="' + route + '"' +
          (activeRoute() === route ? ' class="active" aria-current="page"' : '') + '>' + label + '</button>'
        ).join('') + '</nav>';
    }
    app.innerHTML = '<div class="studio-simple brand-surface"><main class="main' + transition +
      (page === 'editor' ? ' editor-main' : '') + '" id="studio-content" tabindex="-1">' + tabs + content + '</main></div>';
    const captionForm = document.getElementById('p-caption');
    if (captionForm && (!captionForm.elements.asset_id?.value || !captionForm.elements.model?.value)) {
      captionForm.querySelector('[type=submit]').disabled = true;
      if (!captionForm.elements.asset_id?.value) {
        const choose = document.createElement('button');
        choose.type = 'button';
        choose.dataset.action = 'studio-go';
        choose.dataset.route = 'library';
        choose.textContent = 'Add a video in Files & logos';
        captionForm.before(choose);
      }
    }
  };
  if (user && document.querySelector('.studio-primary')) render();
})();
