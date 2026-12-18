/**
 * FreshSupply — header-menus.js
 * The small drop-downs in the header (Contact: call / WhatsApp, and Language).
 * Markup: <div data-menu><button data-menu-btn>…</button><div class="hdr-popover" hidden>…</div></div>
 * Closes on outside tap, Escape, scrolling away from it and when a choice is made.
 * Arrow keys move between the choices.
 */
(function () {
  'use strict';
  var menus = Array.prototype.slice.call(document.querySelectorAll('[data-menu]'));
  if (!menus.length) return;

  function parts(m) { return { btn: m.querySelector('[data-menu-btn]'), pop: m.querySelector('.hdr-popover') }; }
  function items(m) { return Array.prototype.slice.call(m.querySelectorAll('.hdr-opt')); }

  function close(m, refocus) {
    var p = parts(m);
    if (!p.pop || p.pop.hidden) return;
    p.pop.hidden = true;
    p.btn.setAttribute('aria-expanded', 'false');
    if (refocus) p.btn.focus();
  }
  function open(m, focusFirst) {
    menus.forEach(function (o) { if (o !== m) close(o); });
    var p = parts(m);
    p.pop.hidden = false;
    p.btn.setAttribute('aria-expanded', 'true');
    if (focusFirst) { var list = items(m); if (list[0]) list[0].focus(); }
  }

  menus.forEach(function (m) {
    var p = parts(m);
    if (!p.btn || !p.pop) return;
    p.btn.addEventListener('click', function () { p.pop.hidden ? open(m, false) : close(m, false); });
    p.btn.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); open(m, true); }
    });
    p.pop.addEventListener('click', function (e) { if (e.target.closest('.hdr-opt')) close(m, false); });
    p.pop.addEventListener('keydown', function (e) {
      var list = items(m), i = list.indexOf(document.activeElement);
      if (e.key === 'ArrowDown') { e.preventDefault(); list[(i + 1) % list.length].focus(); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); list[(i - 1 + list.length) % list.length].focus(); }
      else if (e.key === 'Home') { e.preventDefault(); list[0].focus(); }
      else if (e.key === 'End') { e.preventDefault(); list[list.length - 1].focus(); }
      else if (e.key === 'Tab') { close(m, false); }
    });
  });

  document.addEventListener('click', function (e) {
    menus.forEach(function (m) { if (!m.contains(e.target)) close(m, false); });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    menus.forEach(function (m) {
      var p = parts(m);
      if (p.pop && !p.pop.hidden) close(m, true);
    });
  });
  window.addEventListener('scroll', function () { menus.forEach(function (m) { close(m, false); }); }, { passive: true });
})();
