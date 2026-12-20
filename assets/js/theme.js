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

  /* Light is the default. "auto" (match the phone) is only used when the customer picked it. */
  function saved() { try { var v = localStorage.getItem(KEY); return v === 'dark' || v === 'auto' ? v : 'light'; } catch (e) { return 'light'; } }
  /* A visitor who is not signed in, on a computer, always gets the light theme and has no way to change it. */
  var wide = window.matchMedia ? window.matchMedia('(min-width: 768px)') : null;
  function locked() { return document.documentElement.hasAttribute('data-guest') && !!wide && wide.matches; }
  function isDark(mode) { return !locked() && (mode === 'dark' || (mode === 'auto' && !!mq && mq.matches)); }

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
    if (locked()) return;
    try { localStorage.setItem(KEY, mode === 'dark' || mode === 'auto' ? mode : 'light'); } catch (e) {}
    apply();
  }

  document.addEventListener('click', function (e) {
    var b = e.target && e.target.closest ? e.target.closest('[data-theme-choice]') : null;
    if (b) set(b.getAttribute('data-theme-choice'));
  });
  if (mq) { if (mq.addEventListener) mq.addEventListener('change', apply); else if (mq.addListener) mq.addListener(apply); }
  if (wide) { if (wide.addEventListener) wide.addEventListener('change', apply); else if (wide.addListener) wide.addListener(apply); }
  window.addEventListener('storage', function (e) { if (e.key === KEY) apply(); });
  apply();
})();
