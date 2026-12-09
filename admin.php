<?php
/**
 * FreshSupply — admin.php (Legacy Redirect)
 * 
 * The admin panel has moved to the admin/ directory with role-based access.
 * This file redirects users to the new admin login or panel pages.
 * Keep for bookmark compatibility.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';

if (session_status() === PHP_SESSION_NONE) session_start();

// Handle logout FIRST — before checking login status
if (isset($_GET['logout'])) {
    logoutAdmin();
    // Session is cleared, now redirect to login
    header('Location: admin/login.php');
    exit;
}

// Already logged in? Go to new admin panel
if (isAdminLoggedIn()) {
    header('Location: admin/index.php');
    exit;
}

// Not logged in — redirect to new login page or legacy password
if (isset($_POST['admin_pass']) && $_POST['admin_pass'] === ADMIN_PASSWORD) {
    loginAdminLegacy($_POST['admin_pass']);
    header('Location: admin/index.php');
    exit;
}

// Not logged in — redirect to new login page
header('Location: admin/login.php');
exit;
