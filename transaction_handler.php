<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if (!isLoggedIn()) {
    $_SESSION['login_error'] = 'Please sign in to place an order.';
    header('Location: ../index.php?prompt=login');
    exit;
}

$action = $_POST['action'] ?? '';
$db     = getDB();
$user   = currentUser();

switch ($action) {

    case 'create':
        $listing_id    = intval($_POST['listing_id'] ?? 0);
        $qty           = max(1, intval($_POST['quantity'] ?? 1));
        $payment_method = trim($_POST['payment_method'] ?? '');
        $notes         = trim($_POST['notes'] ?? '');

        $lst = $db->prepare("SELECT * FROM listings WHERE id = ? AND status = 'live' LIMIT 1");
        $lst->execute([$listing_id]);
        $listing = $lst->fetch();

        if (!$listing) {
            $_SESSION['tx_error'] = 'Listing not available.';
            header('Location: ../dashboard.php#browse');
            exit;
        }

        $unit_price  = $listing['price'];
        $subtotal    = $unit_price * $qty;
        $escrow_fee  = round($subtotal * 0.015, 2);
        $shipping    = 12.00;
        $total       = $subtotal + $escrow_fee + $shipping;

        $stmt = $db->prepare("
            INSERT INTO transactions
                (buyer_id, seller_id, listing_id, quantity, unit_price, escrow_fee, shipping_fee, total_due, status, payment_method, notes)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, 'escrow', ?, ?)
        ");
        $stmt->execute([
            $user['id'], $listing['user_id'], $listing_id,
            $qty, $unit_price, $escrow_fee, $shipping, $total,
            $payment_method, $notes
        ]);

        $db->prepare("UPDATE listings SET stock_qty = GREATEST(stock_qty - ?, 0) WHERE id = ?")
           ->execute([$qty, $listing_id]);

        $_SESSION['tx_success'] = 'Order placed. R ' . number_format($total, 2) . ' in escrow.';
        header('Location: ../dashboard.php#orders');
        exit;

    case 'confirm_receipt':
        $tx_id = intval($_POST['tx_id'] ?? 0);
        $db->prepare("
            UPDATE transactions SET status='complete'
            WHERE id = ? AND buyer_id = ? AND status = 'escrow'
        ")->execute([$tx_id, $user['id']]);
        $_SESSION['tx_success'] = 'Receipt confirmed. Payment released to seller.';
        header('Location: ../dashboard.php#orders');
        exit;

    case 'update_status':
        requireAdmin();
        $tx_id  = intval($_POST['tx_id'] ?? 0);
        $status = $_POST['status'] ?? '';
        $allowed = ['pending','escrow','dispatched','complete','cancelled'];
        if (in_array($status, $allowed)) {
            $db->prepare("UPDATE transactions SET status=? WHERE id=?")
               ->execute([$status, $tx_id]);
        }
        header('Location: ../admin/transactions.php');
        exit;

    default:
        header('Location: ../dashboard.php');
        exit;
}
?>