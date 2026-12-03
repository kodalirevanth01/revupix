'use strict';
(() => {
  const tabs = [...document.querySelectorAll('[data-suite-demo]')];
  const canvas = document.getElementById('ws-demo');
  const slider = document.getElementById('demo-slider');
  const proof = canvas.closest('.proof');
  const playback = document.getElementById('demo-playback');
  const accountDialog = document.getElementById('creator-dialog');
  const playbackLabel = playback.querySelector('span');
  const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const sceneTime = 3600;
  const duration = sceneTime * tabs.length;
  let elapsed = 0;
  let requested = !motion.matches;
  let visible = false;
  let frame = 0;
  let previousTime = null;
  const notes = {
    remove: 'Sample comparison · Drag to inspect',
    repair: 'Illustrated video repair report',
    brand: 'Sample title and signature'
  };

  function showTab(button) {
    for (const tab of tabs) {
      const active = tab === button;
      tab.setAttribute('aria-selected',String(active));
      tab.tabIndex = active ? 0 : -1;
    }
    const mode = button.dataset.suiteDemo;
    canvas.dataset.demoScene = mode;
    canvas.setAttribute('aria-labelledby', button.id);
    slider.hidden = slider.disabled = mode !== 'remove';
    document.getElementById('suite-demo-note').textContent = button.dataset.note || notes[mode];
  }

  function updatePlayback() {
    playback.hidden = false;
    playback.dataset.playing = String(requested);
    playbackLabel.textContent = requested ? 'Pause demo' : elapsed === duration ? 'Replay demo' : elapsed > 0 ? 'Resume demo' : 'Play demo';
  }

  function drawTour() {
    const index = Math.min(tabs.length - 1,Math.floor(elapsed / sceneTime));
    const progress = Math.min(1,(elapsed - index * sceneTime) / sceneTime);
    const tab = tabs[index];
    if (canvas.dataset.demoScene !== tab.dataset.suiteDemo) showTab(tab);
    const smooth = Math.min(1,Math.max(0,(progress - .08) / .8));
    const eased = smooth * smooth * (3 - 2 * smooth);
    proof.style.setProperty('--tour-progress',String(motion.matches ? index / (tabs.length - 1) : elapsed / duration));
    proof.style.setProperty('--scene-progress',motion.matches ? '1' : String(eased));
    if (index === 0 && !motion.matches) {
      slider.value = String(Math.round(51 - 45 * eased));
      canvas.style.setProperty('--split',slider.value + '%');
    }
  }

  function tick(time) {
    frame = 0;
    if (previousTime !== null) elapsed = Math.min(duration,elapsed + time - previousTime);
    previousTime = time;
    drawTour();
    if (elapsed >= duration) {
      requested = false;
      syncPlayback();
    } else {
      frame = requestAnimationFrame(tick);
    }
  }

  function syncPlayback() {
    const active = requested && visible && !document.hidden && !accountDialog.open && proof.isConnected;
    if (active && !frame) {
      previousTime = null;
      frame = requestAnimationFrame(tick);
    } else if (!active) {
      cancelAnimationFrame(frame);
      frame = 0;
      previousTime = null;
    }
    updatePlayback();
  }

  function inspectTab(button) {
    requested = false;
    elapsed = tabs.indexOf(button) * sceneTime;
    syncPlayback();
    showTab(button);
    proof.style.setProperty('--scene-progress','1');
    proof.style.setProperty('--tour-progress',String(elapsed / duration));
  }

  tabs.forEach((button,index) => {
    button.addEventListener('click',() => inspectTab(button));
    button.addEventListener('keydown',event => {
      const positions = {Home:0,End:tabs.length-1,ArrowRight:(index+1)%tabs.length,ArrowLeft:(index+tabs.length-1)%tabs.length};
      if (!(event.key in positions)) return;
      event.preventDefault();
      const next = tabs[positions[event.key]];
      inspectTab(next);
      next.focus();
    });
  });
  function inspectSplit() {
    requested = false;
    syncPlayback();
  }
  slider.addEventListener('pointerdown',inspectSplit);
  slider.addEventListener('input',() => {
    inspectSplit();
    canvas.style.setProperty('--split',slider.value + '%');
  });
  playback.addEventListener('click',() => {
    if (elapsed >= duration) elapsed = 0;
    requested = !requested;
    syncPlayback();
  });
  motion.addEventListener('change',() => {
    if (motion.matches) {
      requested = false;
      proof.style.setProperty('--scene-progress','1');
      syncPlayback();
    }
  });
  document.addEventListener('visibilitychange',syncPlayback);
  new MutationObserver(syncPlayback).observe(accountDialog,{attributes:true,attributeFilter:['open']});
  if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver(([entry]) => {
      visible = entry.intersectionRatio >= .2;
      syncPlayback();
    },{threshold:[0,.2]});
    observer.observe(proof);
    const reveal = new IntersectionObserver(entries => {
      for (const entry of entries) {
        if (!entry.isIntersecting) continue;
        if (!motion.matches) entry.target.classList.add('entering');
        reveal.unobserve(entry.target);
      }
    },{threshold:.12});
    document.querySelectorAll('.workflow-grid article,.plans-grid article,.answers').forEach(section => reveal.observe(section));
  } else {
    requested = false;
    visible = true;
  }
  syncPlayback();

  const search = document.getElementById('feature-search');
  const category = document.getElementById('feature-category');
  const cards = [...document.querySelectorAll('[data-feature-card]')];
  function filter() {
    const term = search.value.trim().toLocaleLowerCase();
    const group = category.value;
    let count = 0;
    for (const card of cards) {
      const inGroup = group === 'All tools' || (group === 'Popular' ? (term || card.dataset.featurePopular === 'yes') : card.dataset.featureGroup === group);
      card.hidden = !(inGroup && card.textContent.toLocaleLowerCase().includes(term));
      if (!card.hidden) count++;
    }
    document.getElementById('feature-count').textContent = count === 1 ? '1 tool' : count + ' tools';
    document.getElementById('feature-empty').hidden = count > 0;
  }
  if (search && category) {
    search.addEventListener('input',filter);
    category.addEventListener('change',filter);
    filter();
  }
  document.querySelectorAll('.mobile-nav nav a').forEach(link => link.addEventListener('click',() => link.closest('details').removeAttribute('open')));
})();
