<?php
// Used by tests/security.php: does the old password-only admin session survive the account check?
// usage: php tests/legacy_admin_probe.php <repo folder> <on|off>   prints "in" or "out"
$_SERVER['REQUEST_METHOD'] = 'GET';
require $argv[1] . '/includes/bootstrap.php';
if (($argv[2] ?? '') === 'on' && !defined('ALLOW_LEGACY_ADMIN')) define('ALLOW_LEGACY_ADMIN', true);
require $argv[1] . '/includes/auth.php';
$_SESSION = ['admin_auth' => true, 'admin_id' => 0, 'admin_username' => 'admin', 'admin_role' => 'full_admin'];
echo isAdminLoggedIn() ? 'in' : 'out';
