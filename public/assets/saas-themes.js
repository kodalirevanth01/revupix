/* Apply before paint; personal preferences never alter the owner's site default. */
'use strict';
(() => {
  const themes = ['paper', 'ivory', 'midnight'];
  const storageKey = 'revupix.theme';
  let pickerSequence = 0, scheduled = false, transientPreference = null;
  const valid = value => themes.includes(value);
  function siteDefault() {
    const value = document.querySelector('meta[name="revupix-default-theme"]')?.content;
    return valid(value) ? value : 'midnight';
  }
  function preference() {
    if (transientPreference !== null) return transientPreference;
    try { const value = window.localStorage.getItem(storageKey); return valid(value) ? value : 'default'; }
    catch { return 'default'; }
  }
  function effective() { const value = preference(); return value === 'default' ? siteDefault() : value; }
  function syncPickers() {
    for (const select of document.querySelectorAll('[data-theme-select]')) select.value = preference();
  }
  function apply() {
    const theme = effective();
    document.documentElement.dataset.revupixTheme = theme;
    document.documentElement.style.colorScheme = theme === 'midnight' ? 'dark' : 'light';
    syncPickers();
    window.dispatchEvent(new CustomEvent('revupix:theme', { detail: { theme, preference: preference(), default: siteDefault() } }));
    return theme;
  }
  function setPreference(value) {
    if (value !== 'default' && !valid(value)) return false;
    try {
      if (value === 'default') window.localStorage.removeItem(storageKey);
      else window.localStorage.setItem(storageKey, value);
      transientPreference = null;
    } catch {
      // Private browsing can deny persistence; still apply the choice to this page.
      transientPreference = value;
      apply();
      return true;
    }
    apply();
    return true;
  }
  function setDefault(value) {
    if (!valid(value)) return false;
    let meta = document.querySelector('meta[name="revupix-default-theme"]');
    if (!meta) { meta = document.createElement('meta'); meta.name = 'revupix-default-theme'; document.head.append(meta); }
    meta.content = value;
    apply();
    return true;
  }
  function mount() {
    scheduled = false;
    for (const target of document.querySelectorAll('[data-theme-picker]')) {
      if (target.querySelector('[data-theme-select]')) continue;
      const id = 'revupix-theme-' + (++pickerSequence);
      target.classList.add('theme-picker');
      target.innerHTML = '<label for="' + id + '"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg><span>Appearance</span><select id="' + id + '" data-theme-select aria-label="Appearance for this browser"><option value="default">Site default</option><option value="paper">Paper · Light</option><option value="ivory">Ivory · Light</option><option value="midnight">Midnight · Dark</option></select></label>';
    }
    syncPickers();
  }
  function scheduleMount() {
    if (scheduled) return;
    scheduled = true;
    (window.requestAnimationFrame || (callback => setTimeout(callback, 0)))(mount);
  }
  window.RevupixTheme = { apply, setPreference, setDefault, getPreference: preference, getDefault: siteDefault, getTheme: effective, mount };
  apply();
  document.addEventListener('change', event => {
    if (event.target?.matches?.('[data-theme-select]')) setPreference(event.target.value);
  });
  window.addEventListener('storage', event => { if (event.key === storageKey || event.key === null) { transientPreference = null; apply(); } });
  function ready() {
    mount();
    if (typeof MutationObserver !== 'undefined') new MutationObserver(scheduleMount).observe(document.body, { childList: true, subtree: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready, { once: true });
  else ready();
})();
