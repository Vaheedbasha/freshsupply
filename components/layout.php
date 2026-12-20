<?php
/**
 * FreshSupply — layout.php
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/auth.php';

$styleCss = assetUrl('assets/css/style.css', true);
?>
<!DOCTYPE html>
<html lang="en"<?= isPublicLoggedIn() ? '' : ' data-guest="1"' ?>>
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
      .fs-sp-logo { width: min(80vw, 320px); aspect-ratio: 900 / 227; background: url('<?= htmlspecialchars(assetUrl('assets/images/brand/logo-full.png', true)) ?>') center / contain no-repeat; animation: fsSpIn .42s cubic-bezier(.34,1.45,.5,1) both; }
      .fs-sp-tag { margin: -6px 0 0; padding: 0 24px; text-align: center; color: #E8E2D0; font: 600 13px/1.3 'Plus Jakarta Sans', system-ui, sans-serif; letter-spacing: .08em; text-transform: uppercase; animation: fsSpWord .32s .38s ease-out both; }
    }
    @keyframes fsSpIn { from { opacity: 0; transform: scale(.55) rotate(-8deg); } to { opacity: 1; transform: none; } }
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
    /* light or dark is on the page before it is drawn, so there is no white flash (theme.js keeps it right afterwards) */
    try { var fst = localStorage.getItem('fs_theme'), fsg = document.documentElement.hasAttribute('data-guest') && window.matchMedia && window.matchMedia('(min-width: 768px)').matches, fsd = !fsg && (fst === 'dark' || (fst === 'auto' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches)); document.documentElement.setAttribute('data-theme', fsd ? 'dark' : 'light'); var fsm = document.getElementById('metaThemeColor'); if (fsm) fsm.setAttribute('content', fsd ? '#17261D' : '#1F3A2A'); } catch (e) {}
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
    <div class="fs-sp-logo" role="presentation"></div>
    <p class="fs-sp-tag">Skip the market rush</p>
  </div>
  <!-- Shown only while the phone has no internet -->
  <div class="fs-pushcard" id="fsPushCard" role="dialog" aria-label="Notifications" hidden>
    <span class="fs-pushcard-ico" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg></span>
    <div class="fs-pushcard-text"><strong>Know when your order is on its way</strong><span>Get order updates, offers and announcements.</span></div>
    <div class="fs-pushcard-btns"><button type="button" class="fs-pushcard-yes" data-push-yes>Turn on</button><button type="button" class="fs-pushcard-no" data-push-no>Not now</button></div>
  </div>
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
    var mark = s.querySelector('.fs-sp-logo');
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
  <script src="<?= htmlspecialchars(assetUrl('assets/js/theme.js', true)) ?>"></script>
  <script src="<?= htmlspecialchars(assetUrl('assets/js/i18n.js', true)) ?>"></script>
  <script src="<?= htmlspecialchars(assetUrl('assets/js/header-menus.js', true)) ?>"></script>
  <script src="<?= htmlspecialchars(assetUrl('assets/js/cart.js', true)) ?>"></script>
  <script>window.FS_PUSH_USER = <?= (function () { try { return isPublicLoggedIn() ? (int)currentPublicUser()['id'] : 0; } catch (Throwable $e) { return 0; } })() ?>;</script>
  <script src="<?= htmlspecialchars(assetUrl('assets/js/push.js', true)) ?>" defer></script>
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
