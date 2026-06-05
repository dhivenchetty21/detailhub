<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/checkout.php';
requireLogin();

$tx_id  = intval($_GET['tx']     ?? 0);
$result = trim($_GET['result']   ?? '');
$db     = getDB();
$buyerId = (int) currentUser()['id'];

if ($result === 'success' && $tx_id > 0) {
    checkoutMarkGroupEscrow($db, $tx_id, $buyerId);
    $_SESSION['tx_success'] = 'Payment successful! Your order #' . $tx_id . ' is now in escrow.';
} elseif ($tx_id > 0) {
    $stmt = $db->prepare("SELECT id FROM transactions WHERE id = ? AND buyer_id = ? LIMIT 1");
    $stmt->execute([$tx_id, $buyerId]);
    if ($stmt->fetch()) {
        checkoutRevertCancelled($db, $tx_id);
    }
    $_SESSION['tx_error'] = 'Payment was cancelled. Your order has not been charged.';
}

header('Location: dashboard.php#orders');
exit;
?>