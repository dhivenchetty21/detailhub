<?php
// PayFast instant transaction notification (server-to-server)
require_once 'includes/db.php';
require_once 'includes/checkout.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(400);
    exit;
}

$db = getDB();

$pfData = [];
foreach ($_POST as $key => $val) {
    $pfData[$key] = stripslashes($val);
}

$payment_status = $pfData['payment_status'] ?? '';
$m_payment_id   = intval($pfData['m_payment_id'] ?? 0);

if ($payment_status === 'COMPLETE' && $m_payment_id > 0) {
    $groupIds = checkoutOrderGroupIds($db, $m_payment_id);
    $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
    $db->prepare("
        UPDATE transactions SET status = 'escrow'
        WHERE id IN ($placeholders) AND status = 'pending'
    ")->execute($groupIds);
}

if ($payment_status === 'CANCELLED' && $m_payment_id > 0) {
    checkoutRevertCancelled($db, $m_payment_id);
}

http_response_code(200);
echo 'OK';
exit;
?>