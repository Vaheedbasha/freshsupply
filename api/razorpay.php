<?php
/**
 * FreshSupply - api/razorpay.php
 * Online payment (Razorpay) is switched off: every order is paid on delivery, in cash or by UPI.
 * This file only exists so that a copy of the old endpoint left on a server by an earlier publish
 * is replaced and answers "gone". It runs no payment code.
 */
http_response_code(410);
header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode(['success' => false, 'message' => 'Online payment is not available. Please pay on delivery.']);
