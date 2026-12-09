<?php
/**
 * FreshSupply - api/csrf.php
 * Returns the CSRF token for the current session. Pages normally get the token from the
 * <meta name="csrf-token"> tag that includes/bootstrap.php injects; this endpoint is for
 * scripts and tests.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode(['token' => fs_csrf_token()]);
