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
  <?= fs_brand_icons() ?>
  <meta name="theme-color" content="#0E7A3A">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-design.css', true)) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
</head>
<body class="admin-login">
  <script>try{if(localStorage.getItem('fs_dark_mode')==='1')document.body.classList.add('dark-mode');}catch(e){}</script>
  <main class="login-wrap">
    <div class="login-card">
      <div class="login-brand">
        <div class="login-mark" aria-hidden="true"><img src="<?= htmlspecialchars(assetUrl('assets/images/brand/symbol-on-green.svg', true)) ?>" alt="" width="26" height="26"></div>
        <div>
          <h1>FreshSupply</h1>
          <p><?= htmlspecialchars($subtitle) ?></p>
        </div>
      </div>
<?php }

function adminAuthBottom(): void { ?>
    </div>
    <div class="login-footer">
      <a href="../index.php">Back to store</a>
    </div>
  </main>
</body>
</html>
<?php }
