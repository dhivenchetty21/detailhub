<?php
// Auto-submit single-item checkout (e.g. after login from Buy Now)
require_once 'includes/auth.php';
require_once 'includes/db.php';

if (!isLoggedIn() || isAdmin()) {
    header('Location: index.php?prompt=login');
    exit;
}

$checkout = $_SESSION['instant_checkout'] ?? null;
unset($_SESSION['instant_checkout']);

if (!$checkout || empty($checkout['listing_id'])) {
    header('Location: dashboard.php');
    exit;
}

$listingId = (int) $checkout['listing_id'];
$quantity  = max(1, (int) ($checkout['quantity'] ?? 1));
$method    = 'BANK_TRANSFER';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>DetailHub — Starting checkout…</title>
</head>
<body>
<form id="co-form" method="POST" action="pay.php">
  <input type="hidden" name="listing_id" value="<?= $listingId ?>">
  <input type="hidden" name="quantity" value="<?= $quantity ?>">
  <input type="hidden" name="payment_method" value="<?= htmlspecialchars($method) ?>">
</form>
<script>document.getElementById('co-form').submit();</script>
</body>
</html>
