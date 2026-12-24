<?php
/**
 * FreshSupply, the card used by the signed-out admin pages (sign in, forgot, reset).
 */
function adminAuthTop(string $subtitle): void { ?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="robots" content="noindex, nofollow">
  <title>FreshSupply Admin</title>
  <?= fs_brand_icons(true) ?>
  <meta name="theme-color" content="#1a7f4b">
  <script>try{if(localStorage.getItem('fs_dark_mode')==='1')document.documentElement.setAttribute('data-bs-theme','dark');}catch(e){}</script>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@1.8.5/dist/css/tabler.min.css" integrity="sha256-uNj6NW97d4rpywd1zEkzwBWNRWIV/pLHw2cXlAM4MQY=" crossorigin="anonymous">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
  <script src="<?= htmlspecialchars(assetUrl('assets/js/admin-ui.js', true)) ?>" defer></script>
</head>
<body class="admin-login">
  <script>try{if(localStorage.getItem('fs_dark_mode')==='1')document.body.classList.add('dark-mode');}catch(e){}</script>
  <main class="login-wrap">
    <div class="login-card">
      <div class="login-brand">
        <div class="login-mark" aria-hidden="true"><img src="<?= htmlspecialchars(assetUrl('assets/images/icons/admin-icon-192.png', true)) ?>" alt="" width="52" height="52"></div>
        <div>
          <h1>FreshSupply</h1>
          <p><?= htmlspecialchars($subtitle) ?></p>
        </div>
      </div>
<?php }

function adminAuthBottom(): void { ?>
    </div>
    <div class="admin-install login-install" data-admin-install hidden>
      <button type="button" class="btn-outline" data-admin-install-btn>Install admin app</button>
      <p data-admin-install-help hidden></p>
    </div>
    <div class="login-footer">
      <a href="../index.php">Back to store</a>
    </div>
  </main>
</body>
</html>
<?php }
