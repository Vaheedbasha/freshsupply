<?php
/**
 * FreshSupply - old order confirmation page.
 * The confirmation now appears on the cart page right after an order is placed.
 * This file only forwards old links to Track Order, which asks for the phone number first,
 * so an order ID alone no longer shows anyone's address or items.
 */
$id = preg_replace('/[^A-Za-z0-9\-]/', '', (string)($_GET['order_id'] ?? ''));
header('Location: track-order.php' . ($id !== '' ? '?order_id=' . rawurlencode($id) : ''), true, 302);
exit;
