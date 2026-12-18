/**
 * FreshSupply, light / dark appearance.
 * The choice is kept in localStorage "fs_theme": "light", "dark", or nothing (= match the phone).
 * <html data-theme="dark|light"> is what the stylesheet reads. An inline snippet in the page head sets it
 * before the first paint; this file keeps it right afterwards and runs the Appearance buttons in Account.
 */
(function () {
  'use strict';
  var KEY = 'fs_theme', BAR = { dark: '#17261D', light: '#1F3A2A' };
  var mq = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

  function saved() { try { var v = localStorage.getItem(KEY); return v === 'dark' || v === 'light' ? v : 'auto'; } catch (e) { return 'auto'; } }
  function isDark(mode) { return mode === 'dark' || (mode === 'auto' && !!mq && mq.matches); }

  function mark(mode) {
    document.querySelectorAll('[data-theme-choice]').forEach(function (b) {
      b.setAttribute('aria-checked', String(b.getAttribute('data-theme-choice') === mode));
    });
  }
  function apply() {
    var mode = saved(), dark = isDark(mode);
    document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
    var meta = document.getElementById('metaThemeColor');
    if (meta) meta.setAttribute('content', dark ? BAR.dark : BAR.light);
    mark(mode);
  }
  function set(mode) {
    try { if (mode === 'light' || mode === 'dark') localStorage.setItem(KEY, mode); else localStorage.removeItem(KEY); } catch (e) {}
    apply();
  }

  document.addEventListener('click', function (e) {
    var b = e.target && e.target.closest ? e.target.closest('[data-theme-choice]') : null;
    if (b) set(b.getAttribute('data-theme-choice'));
  });
  if (mq) { if (mq.addEventListener) mq.addEventListener('change', apply); else if (mq.addListener) mq.addListener(apply); }
  window.addEventListener('storage', function (e) { if (e.key === KEY) apply(); });
  apply();
})();
