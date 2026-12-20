/**
 * FreshSupply — offers.js
 * The offer strip above the vegetables: slides by itself when there is more than one offer,
 * can be swiped, pauses while touched or out of view, and the cross closes it until the offers change.
 * With "reduce motion" on, it still changes slide on its own but without the sliding animation.
 * No timers run while the strip is closed, hidden, off screen or the tab is in the background.
 */
(function () {
  'use strict';
  var box = document.getElementById('fsOffers');
  var track = document.getElementById('fsOffersTrack');
  var close = document.getElementById('fsOffersClose');
  if (!box || !track) return;

  var slides = track.children.length;
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var STEP_MS = 4200;
  var timer = null, current = 0, visible = true, held = false;

  function go(i) {
    current = (i + slides) % slides;
    track.scrollTo({ left: current * track.clientWidth, behavior: reduce ? 'auto' : 'smooth' });
    dots();
  }
  var dotEls = Array.prototype.slice.call(box.querySelectorAll('#fsOffersDots i'));
  function dots() { dotEls.forEach(function (d, k) { d.classList.toggle('on', k === current); }); }
  function stop() { if (timer) { clearInterval(timer); timer = null; } }
  function play() {
    stop();
    if (slides < 2 || box.hidden || !visible || held || document.hidden) return;
    timer = setInterval(function () { go(current + 1); }, STEP_MS);
  }

  // A swipe moves the strip too: keep the counter in step with where it rests
  var settle = null;
  track.addEventListener('scroll', function () {
    clearTimeout(settle);
    settle = setTimeout(function () { current = Math.round(track.scrollLeft / (track.clientWidth || 1)); dots(); }, 90);
  }, { passive: true });

  // Pause while a finger, pointer or keyboard focus is on it
  function hold(on) { held = on; on ? stop() : play(); }
  track.addEventListener('pointerdown', function () { hold(true); }, { passive: true });
  ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (ev) {
    track.addEventListener(ev, function () { setTimeout(function () { hold(false); }, 2500); }, { passive: true });
  });
  box.addEventListener('focusin', function () { hold(true); });
  box.addEventListener('focusout', function () { hold(false); });
  document.addEventListener('visibilitychange', play);

  if ('IntersectionObserver' in window) {
    new IntersectionObserver(function (entries) { visible = entries[0].isIntersecting; play(); }).observe(box);
  }

  if (close) {
    close.addEventListener('click', function () {
      box.hidden = true;
      stop();
      try { localStorage.setItem('fs_offers_closed', box.dataset.sig || '1'); } catch (e) {}
    });
  }
  window.addEventListener('resize', function () { track.scrollTo({ left: current * track.clientWidth, behavior: 'auto' }); });

  // The small "+" on an offer linked to a vegetable: adds one pack (250 g, or 1 piece) like ADD on its card
  var adds = Array.prototype.slice.call(box.querySelectorAll('.fs-offer-add'));
  function paintAdds() {
    adds.forEach(function (b) {
      var inCart = typeof Cart !== 'undefined' && Cart.has(b.getAttribute('data-veg'));
      b.classList.toggle('is-in', inCart);
      b.setAttribute('aria-pressed', inCart ? 'true' : 'false');
      var t = b.querySelector('.fs-offer-add-t'); if (t) t.textContent = inCart ? 'Added' : 'Add';
    });
  }
  adds.forEach(function (b) {
    b.addEventListener('click', function () {
      var id = b.getAttribute('data-veg');
      if (typeof Cart !== 'undefined' && Cart.has(id)) { if (typeof showToast === 'function') showToast('Already in your cart'); return; }
      if (typeof plusTap !== 'function' || typeof VEGETABLES === 'undefined' || !VEGETABLES.length) { if (typeof showToast === 'function') showToast('Prices are still loading, try again in a moment.'); return; }
      plusTap(id, window.matchMedia('(min-width: 768px)').matches ? 'd' : 'm');
      paintAdds();
    });
  });
  window.addEventListener('fs:cart', paintAdds);
  window.addEventListener('fs:ready', paintAdds);
  paintAdds();
  play();
})();
