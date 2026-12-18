<?php
/**
 * FreshSupply — layout.php
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/auth.php';

$styleCss = assetUrl('assets/css/style.css', true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <script>
    /* App intro: only in the installed app, once per launch, never with reduced motion */
    try { if (sessionStorage.getItem('fs_splash') || (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) document.documentElement.className += ' no-splash'; } catch (e) {}
  </script>
  <style>
    #fsSplash { display: none; }
    @media (display-mode: standalone) {
      html:not(.no-splash) #fsSplash { position: fixed; inset: 0; z-index: 99999; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 18px; background: #1F3A2A; transition: opacity .32s ease, visibility .32s; }
      html:not(.no-splash) #fsSplash.done { opacity: 0; visibility: hidden; pointer-events: none; }
      .fs-sp-mark { position: relative; width: 112px; height: 112px; animation: fsSpIn .42s cubic-bezier(.34,1.45,.5,1) both; }
      .fs-sp-mark svg { position: relative; display: block; width: 100%; height: 100%; }
      .fs-sp-mark::before { content: ""; position: absolute; inset: -14px; border-radius: 50%; border: 2px solid rgba(255,196,20,.55); animation: fsSpRing .8s .1s ease-out both; }
      .fs-sp-word { width: 150px; height: auto; animation: fsSpWord .32s .2s ease-out both; }
      .fs-sp-tag { margin: -6px 0 0; padding: 0 24px; text-align: center; color: #FFE9A8; font: 600 13px/1.3 'Plus Jakarta Sans', system-ui, sans-serif; letter-spacing: .08em; text-transform: uppercase; animation: fsSpWord .32s .38s ease-out both; }
    }
    @keyframes fsSpIn { from { opacity: 0; transform: scale(.55) rotate(-8deg); } to { opacity: 1; transform: none; } }
    @keyframes fsSpRing { from { opacity: 1; transform: scale(.7); } to { opacity: 0; transform: scale(1.5); } }
    @keyframes fsSpWord { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
  </style>
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="theme-color" content="#1F3A2A" id="metaThemeColor">
  <meta name="fs-logged-in" content="<?= isPublicLoggedIn() ? (int)currentPublicUser()['id'] : '0' ?>">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="FreshSupply">
  <link rel="manifest" href="<?= htmlspecialchars(assetUrl('manifest.json', true)) ?>">
  <title>FreshSupply | <?= htmlspecialchars($pageTitle ?? 'Order') ?></title>
  <?= fs_brand_icons() ?>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
  <link rel="stylesheet" href="<?= htmlspecialchars($styleCss) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/ordering.css', true)) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/components.css', true)) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/public-md3.css', true)) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Noto+Sans+Devanagari:wght@500;600;700&family=Noto+Sans+Telugu:wght@500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-design.css', true)) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-premium.css', true)) ?>">
  <script>
    /* the saved language is on the page before it is drawn, so Hindi and Telugu get their own fonts at once */
    try { var fsl = localStorage.getItem('fs_lang'); if (fsl === 'hi' || fsl === 'te') document.documentElement.lang = fsl; } catch (e) {}
    window.APP_BASE = <?= json_encode(appBaseUrl()) ?>;
    window.fsUrl = function(path) {
      const base = (window.APP_BASE || '').replace(/\/$/, '');
      const p = String(path).replace(/^\//, '');
      return (base ? base + '/' : '/') + p;
    };
  </script>
</head>
<body>
  <div id="fsSplash" aria-hidden="true">
    <div class="fs-sp-mark"><svg viewBox="0 0 256 256" focusable="false"><path fill="#FFC414" fill-rule="evenodd" d="M48.27 200.2 L61.89 114.2 C67.59 78.2 93.19 61.8 129.31 61 C161.44 60.2 184.54 55.8 209.07 39.8 C195.31 76.2 167.68 96.6 131.26 99.2 L97.46 99.2 L94.14 120.2 L143.54 120.2 C151.94 120.2 156.25 125.8 154.92 134.2 C153.59 142.6 147.5 148.2 139.1 148.2 L89.7 148.2 L81.47 200.2 C80.68 205.2 77.2 208.2 72.2 208.2 L55 208.2 C50 208.2 47.48 205.2 48.27 200.2ZM104.33 87.4 C133.05 77.8 164.68 65 192.62 50.2 C165.52 69.8 135.96 82.2 104.33 87.4Z"/></svg></div>
    <img class="fs-sp-word" src="<?= htmlspecialchars(assetUrl('assets/images/brand/wordmark-on-green.svg', true)) ?>" alt="" width="150" height="28">
    <p class="fs-sp-tag">Skip the market rush</p>
  </div>
  <!-- Shown only while the phone has no internet -->
  <div id="fsOffline" class="fs-offline" role="status" aria-live="polite" hidden><span id="fsOfflineText">You are offline. You can look around, but ordering needs internet.</span></div>
  <!-- Skip to main content link for keyboard users -->
  <a href="#main-content" class="skip-to-content" id="skipLink">
    Skip to main content
  </a>

  <!-- ARIA live region for toast notifications -->
  <div id="ariaToastAnnounce" class="visually-hidden" aria-live="polite" aria-atomic="true"></div>

  <?php include __DIR__ . '/header.php'; ?>
  <!-- The Account tab in the bottom bar is the way back from these pages, so there is no second "Account" link here -->
  <?= $pageBody ?? '' ?>
  <footer class="site-footer">
    <nav aria-label="Policies and help">
      <a href="about.php">About</a>
      <a href="faq.php">FAQ</a>
      <a href="customer-support.php">Contact</a>
      <a href="privacy-policy.php">Privacy Policy</a>
      <a href="terms.php">Terms and Conditions</a>
      <a href="refund-policy.php">Refund and Cancellation</a>
    </nav>
    <p>FreshSupply. Wholesale vegetables for hotels, restaurants and households.</p>
  </footer>
  <?php include __DIR__ . '/footer.php'; ?>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL" crossorigin="anonymous"></script>
  <script>
  /* App intro. It leaves once the first catalogue is drawn, but never before it has played in full:
     the hold is counted from the moment the animation really starts on screen (not from when this script ran,
     which on a slow first load is long before anything is painted). At most 2.5 s, whatever happens. */
  (function () {
    var s = document.getElementById('fsSplash');
    if (!s || getComputedStyle(s).display === 'none') { if (s) s.remove(); return; }
    try { sessionStorage.setItem('fs_splash', '1'); } catch (e) {}
    var HOLD = 1000, ready = false, started = 0, gone = false;
    function fade() { s.classList.add('done'); setTimeout(function () { s.remove(); }, 380); }
    function go() {
      if (gone || !ready || !started) return;
      gone = true;
      setTimeout(fade, Math.max(0, HOLD - (performance.now() - started)));
    }
    var mark = s.querySelector('.fs-sp-mark');
    if (mark) mark.addEventListener('animationstart', function () { if (!started) { started = performance.now(); go(); } });
    window.addEventListener('fs:ready', function () { ready = true; go(); });
    window.addEventListener('load', function () { if (!document.getElementById('veggieListMobile')) { ready = true; go(); } });
    setTimeout(function () { ready = true; if (!started) started = performance.now() - HOLD; go(); }, 2500);
  })();
  </script>
  <script>
  /* Offline banner: tells the customer when the phone loses internet, and when it is back */
  (function () {
    var bar = document.getElementById('fsOffline'), txt = document.getElementById('fsOfflineText'), hideT;
    if (!bar) return;
    var MSG_OFF = 'You are offline. You can look around, but ordering needs internet.', MSG_ON = 'Back online';
    function say(m) { txt.textContent = m; }
    function off() { clearTimeout(hideT); bar.classList.remove('is-back'); say(MSG_OFF); bar.hidden = false; }
    function on() { if (bar.hidden) return; bar.classList.add('is-back'); say(MSG_ON); hideT = setTimeout(function () { bar.hidden = true; bar.classList.remove('is-back'); }, 2500); }
    window.addEventListener('offline', off);
    window.addEventListener('online', on);
    if (navigator.onLine === false) off();
  })();
  </script>
  <script src="<?= htmlspecialchars(assetUrl('assets/js/i18n.js', true)) ?>"></script>
  <script src="<?= htmlspecialchars(assetUrl('assets/js/header-menus.js', true)) ?>"></script>
  <script src="<?= htmlspecialchars(assetUrl('assets/js/cart.js', true)) ?>"></script>
  <?php foreach (($pageScripts ?? []) as $src): ?>
    <script src="<?= htmlspecialchars(assetUrl($src, true)) ?>"></script>
  <?php endforeach; ?>
  <script>
  (function(){
    const btn=document.getElementById('backToTop');
    if(!btn) return;
    window.addEventListener('scroll',function(){ btn.classList.toggle('visible',window.scrollY>300); },{passive:true});
  })();
  
  // ── PWA Service Worker Registration ──────────────────────────
  if ('serviceWorker' in navigator) {
    const swUrl = fsUrl('service-worker.js');
    window.addEventListener('load', () => {
      navigator.serviceWorker.register(swUrl).then(reg => {
        // Check for updates on page load
        reg.update();
      }).catch(() => {});
    });
  }
  
  // ── Install app (bar on the shop page, row under Account) ───
  // Chrome offers its install prompt only after a tap and about 30 seconds on the site, and
  // iPhone never does. So phones see the option at once, with the menu steps until a prompt exists.
  (function () {
    const bar = document.getElementById('installBar');
    const box = document.getElementById('pwaInstallBox');
    if (!bar && !box) return; // other pages: leave the browser's own install offer alone
    const installed = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    if (installed) return;
    const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent)
      || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const isPhone = isIos || /android/i.test(navigator.userAgent);
    const steps = isIos ? 'Tap Share, then Add to Home Screen' : 'Tap the \u22ee menu, then Add to Home screen';
    const KEY = 'fs_install_closed', TWO_WEEKS = 14 * 24 * 3600 * 1000;
    let closed = false;
    try { closed = Date.now() - Number(localStorage.getItem(KEY) || 0) < TWO_WEEKS; } catch (e) {}
    let prompt = null;
    const help = document.getElementById('pwaInstallHelp');
    const show = () => { if (box) box.hidden = false; if (bar && !closed) bar.hidden = false; };
    const hideBar = () => {
      closed = true;
      if (bar) bar.hidden = true;
      try { localStorage.setItem(KEY, String(Date.now())); } catch (e) {}
    };
    const ask = () => {
      prompt.prompt();
      prompt.userChoice.then(choice => {
        prompt = null;
        if (choice.outcome === 'accepted') { hideBar(); if (box) box.hidden = true; }
      });
    };
    if (isPhone) show();
    window.addEventListener('beforeinstallprompt', e => {
      if (!box && closed) return;
      e.preventDefault(); prompt = e; show();
    });
    window.addEventListener('appinstalled', () => { hideBar(); if (box) box.hidden = true; });
    if (bar) {
      document.getElementById('installBarBtn').addEventListener('click', () => {
        if (prompt) return ask();
        document.getElementById('installBarHint').textContent = steps;
      });
      document.getElementById('installBarClose').addEventListener('click', hideBar);
    }
    if (box) {
      const btn = document.getElementById('pwaInstallBtn');
      help.textContent = steps + '.';
      btn.addEventListener('click', () => {
        if (prompt) return ask();
        help.hidden = !help.hidden;
        btn.setAttribute('aria-expanded', String(!help.hidden));
      });
    }
  })();
  
  </script>
</body>
</html>
