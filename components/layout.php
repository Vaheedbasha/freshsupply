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
  
  // ── Install app (the row under Account) ─────────────────────
  // Android and desktop Chrome hand us a prompt; iPhone only has Share > Add to Home Screen.
  (function () {
    const btn = document.getElementById('pwaInstallBtn');
    if (!btn) return; // other pages: leave the browser's own install offer alone
    const box = document.getElementById('pwaInstallBox');
    const help = document.getElementById('pwaInstallHelp');
    const installed = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent)
      || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    let prompt = null;
    const show = on => { box.hidden = !on; if (!on) help.hidden = true; };
    if (installed) return;
    if (isIos) show(true);
    window.addEventListener('beforeinstallprompt', e => { e.preventDefault(); prompt = e; show(true); });
    window.addEventListener('appinstalled', () => show(false));
    btn.addEventListener('click', () => {
      if (!prompt) { help.hidden = !help.hidden; btn.setAttribute('aria-expanded', String(!help.hidden)); return; }
      prompt.prompt();
      prompt.userChoice.then(choice => { prompt = null; if (choice.outcome === 'accepted') show(false); });
    });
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
