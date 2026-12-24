/**
 * FreshSupply admin - admin-install.js
 * "Install admin app": the admin goes on the home screen as its own app, next to the shop's, with its own icon.
 * A page offers it with [data-admin-install] around a [data-admin-install-btn] and a [data-admin-install-help].
 */
(function () {
  'use strict';
  var standalone = (window.matchMedia && matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true;
  // The admin app starts at index.php#app (the mark survives the sign-in redirects). Without the mark,
  // a standalone window may be the shop's app showing an admin page, where installing is still wanted.
  var inAdminApp = false;
  try {
    if (standalone && location.hash === '#app') sessionStorage.setItem('fs_admin_app', '1');
    inAdminApp = standalone && sessionStorage.getItem('fs_admin_app') === '1';
  } catch (e) {}

  var boxes = document.querySelectorAll('[data-admin-install]');
  if (!boxes.length) return;
  var ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var steps = ios
    ? 'Open this page in Safari, tap the Share button, then "Add to Home Screen".'
    : 'Open the browser menu (⋮) and tap "Install app" or "Add to Home screen". If you are inside the shop app, open this page in Chrome first.';
  var offer = null;

  boxes.forEach(function (box) {
    box.hidden = inAdminApp;
    var help = box.querySelector('[data-admin-install-help]');
    box.querySelector('[data-admin-install-btn]').addEventListener('click', function () {
      if (offer) { offer.prompt(); offer.userChoice.then(function () { offer = null; }); return; }
      help.textContent = steps;
      help.hidden = !help.hidden;
    });
  });

  window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); offer = e; });
  window.addEventListener('appinstalled', function () {
    boxes.forEach(function (box) {
      box.querySelector('[data-admin-install-btn]').hidden = true;
      var help = box.querySelector('[data-admin-install-help]');
      help.textContent = 'Installed. Open "FS Admin" from your home screen.';
      help.hidden = false;
    });
  });
})();
