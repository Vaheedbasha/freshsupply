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
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <meta name="theme-color" content="#2E7D32" id="metaThemeColor">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="FreshSupply">
  <link rel="manifest" href="<?= htmlspecialchars(assetUrl('manifest.json', true)) ?>">
  <link rel="apple-touch-icon" href="<?= htmlspecialchars(assetUrl('assets/images/vegetables/placeholder.svg', true)) ?>">
  <title>FreshSupply — <?= htmlspecialchars($pageTitle ?? 'Order') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
  <link rel="stylesheet" href="<?= htmlspecialchars($styleCss) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/ordering.css', true)) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/components.css', true)) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/public-md3.css', true)) ?>">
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
  <!-- Skip to main content link for keyboard users -->
  <a href="#main-content" class="skip-to-content" id="skipLink">
    Skip to main content
  </a>

  <!-- ARIA live region for toast notifications -->
  <div id="ariaToastAnnounce" class="visually-hidden" aria-live="polite" aria-atomic="true"></div>

  <?php include __DIR__ . '/header.php'; ?>
  <?= $pageBody ?? '' ?>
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
  
  // ── PWA Install Prompt ───────────────────────────────────────
  let deferredPrompt = null;
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
    // Show install button on supported browsers
    const installBtn = document.getElementById('pwaInstallBtn');
    if (installBtn) installBtn.style.display = 'flex';
  });
  
  window.installPWA = function() {
    if (!deferredPrompt) return;
    deferredPrompt.prompt();
    deferredPrompt.userChoice.then(() => { deferredPrompt = null; });
    const btn = document.getElementById('pwaInstallBtn');
    if (btn) btn.style.display = 'none';
  };
  
  // ── Dark Mode Toggle ─────────────────────────────────────────
  function toggleDarkMode() {
    document.body.classList.toggle('dark-mode');
    const isDark = document.body.classList.contains('dark-mode');
    localStorage.setItem('fs_dark_mode', isDark ? '1' : '0');
    const icon = document.getElementById('darkModeIcon');
    if (icon) icon.textContent = isDark ? '☀️' : '🌙';
  }
  (function() {
    if (localStorage.getItem('fs_dark_mode') === '1') {
      document.body.classList.add('dark-mode');
      const icon = document.getElementById('darkModeIcon');
      if (icon) icon.textContent = '☀️';
    }
  })();
  </script>
</body>
</html>
