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
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="theme-color" content="#065F46" id="metaThemeColor">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="FreshSupply">
  <link rel="manifest" href="<?= htmlspecialchars(assetUrl('manifest.json', true)) ?>">
  <link rel="apple-touch-icon" href="<?= htmlspecialchars(assetUrl('assets/images/icons/apple-touch-icon.png', true)) ?>">
  <title>FreshSupply | <?= htmlspecialchars($pageTitle ?? 'Order') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
  <link rel="stylesheet" href="<?= htmlspecialchars($styleCss) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/ordering.css', true)) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/components.css', true)) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/public-md3.css', true)) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-design.css', true)) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-premium.css', true)) ?>">
  <script>
    window.APP_BASE = <?= json_encode(appBaseUrl()) ?>;
    window.fsUrl = function(path) {
      const base = (window.APP_BASE || '').replace(/\/$/, '');
      const p = String(path).replace(/^\//, '');
      return (base ? base + '/' : '/') + p;
    };
  </script>
</head>
<body>
<script>try{if(localStorage.getItem('fs_dark_mode')==='1')document.body.classList.add('dark-mode');}catch(e){}</script>
  <!-- Skip to main content link for keyboard users -->
  <a href="#main-content" class="skip-to-content" id="skipLink">
    Skip to main content
  </a>

  <!-- ARIA live region for toast notifications -->
  <div id="ariaToastAnnounce" class="visually-hidden" aria-live="polite" aria-atomic="true"></div>

  <?php include __DIR__ . '/header.php'; ?>
  <?php if (in_array(basename($_SERVER['PHP_SELF'], '.php'), ['track-order', 'customer-support', 'about', 'faq', 'privacy-policy', 'terms', 'refund-policy'], true)): ?>
  <a class="fs-back d-md-none" href="my-account.php">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
    Account
  </a>
  <?php endif; ?>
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
  
  // ── Theme toggle (icon button; the icon swap is CSS, this only keeps state) ──
  function syncThemeButton() {
    const isDark = document.body.classList.contains('dark-mode');
    const btn = document.getElementById('themeToggle');
    if (btn) {
      btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
      btn.setAttribute('aria-label', isDark ? 'Switch to light theme' : 'Switch to dark theme');
    }
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute('content', isDark ? '#0B2E22' : '#065F46');
  }
  function toggleDarkMode() {
    document.body.classList.toggle('dark-mode');
    try { localStorage.setItem('fs_dark_mode', document.body.classList.contains('dark-mode') ? '1' : '0'); } catch (e) {}
    syncThemeButton();
  }
  (function() {
    try { if (localStorage.getItem('fs_dark_mode') === '1') document.body.classList.add('dark-mode'); } catch (e) {}
    syncThemeButton();
  })();
  </script>
</body>
</html>
