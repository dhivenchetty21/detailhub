<?php

require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/cart_handler.php';
require_once 'includes/checkout.php';

if (!isLoggedIn()) {
    $_SESSION['login_error'] = 'Please sign in to complete your purchase.';
    header('Location: index.php?prompt=login');
    exit;
}
if (isAdmin()) {
    $_SESSION['tx_error'] = 'Admin accounts use the admin panel only.';
    header('Location: admin/admdashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

$user   = currentUser();
$db     = getDB();
$method = trim($_POST['payment_method'] ?? 'BANK_TRANSFER');
$notes  = trim($_POST['notes'] ?? '');
$isCart = ($_POST['checkout_mode'] ?? '') === 'cart';

$lineItems   = [];
$primaryId   = 0;
$itemName    = '';
$itemDesc    = '';
$total       = 0.0;

if ($isCart) {
    $cartItems = cartGetItems($db);
    if (empty($cartItems)) {
        $_SESSION['cart_error'] = 'Your cart is empty.';
        header('Location: cart.php');
        exit;
    }

    $subtotal = 0.0;
    foreach ($cartItems as $item) {
        $p = $item['product'];
        if ((int) $p['user_id'] === (int) $user['id']) {
            $_SESSION['cart_error'] = 'You cannot buy your own listing: ' . $p['title'];
            header('Location: cart.php');
            exit;
        }
        $subtotal += $item['subtotal'];
        $lineItems[] = [
            'listing_id' => (int) $p['id'],
            'seller_id'  => (int) $p['user_id'],
            'title'      => $p['title'],
            'quantity'   => (int) $item['qty'],
            'unit_price' => (float) $p['price'],
            'subtotal'   => (float) $item['subtotal'],
        ];
    }

    $fees  = checkoutCalculateFees($subtotal);
    $total = $fees['total_due'];

    $db->beginTransaction();
    try {
        $first = true;
        foreach ($lineItems as $line) {
            $lineEscrow   = $first ? $fees['escrow_fee'] : 0.0;
            $lineShipping = $first ? $fees['shipping_fee'] : 0.0;
            $lineTotal    = $first ? $total : $line['subtotal'];
            $lineNotes    = $first ? $notes : ('order_group:' . $primaryId);

            $ins = $db->prepare("
                INSERT INTO transactions
                    (buyer_id, seller_id, listing_id, quantity, unit_price,
                     escrow_fee, shipping_fee, total_due, status, payment_method, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?)
            ");
            $ins->execute([
                $user['id'], $line['seller_id'], $line['listing_id'],
                $line['quantity'], $line['unit_price'],
                $lineEscrow, $lineShipping, $lineTotal,
                $method, $lineNotes,
            ]);

            if ($first) {
                $primaryId = (int) $db->lastInsertId();
                $first = false;
            }

            $db->prepare("UPDATE listings SET stock_qty = GREATEST(stock_qty - ?, 0) WHERE id = ?")
               ->execute([$line['quantity'], $line['listing_id']]);
            unset($_SESSION['cart'][$line['listing_id']]);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        $_SESSION['cart_error'] = 'Checkout failed. Please try again.';
        header('Location: cart.php');
        exit;
    }

    $count    = count($lineItems);
    $itemName = 'DetailHub Cart (' . $count . ' item' . ($count !== 1 ? 's' : '') . ')';
    $itemDesc = 'DetailHub Order #' . $primaryId . ' — ' . $count . ' items';
} else {
    $listing_id = intval($_POST['listing_id'] ?? 0);
    $quantity   = max(1, intval($_POST['quantity'] ?? 1));

    $stmt = $db->prepare("
        SELECT l.*, u.username AS seller_name, u.id AS seller_id
        FROM listings l
        JOIN users u ON l.user_id = u.id
        WHERE l.id = ? AND l.status = 'live'
        LIMIT 1
    ");
    $stmt->execute([$listing_id]);
    $listing = $stmt->fetch();

    if (!$listing) {
        $_SESSION['tx_error'] = 'Listing no longer available.';
        header('Location: dashboard.php#browse');
        exit;
    }

    if ($listing['seller_id'] == $user['id']) {
        $_SESSION['tx_error'] = 'You cannot buy your own listing.';
        header('Location: dashboard.php#browse');
        exit;
    }

    $unit_price = floatval($listing['price']);
    $subtotal   = $unit_price * $quantity;
    $fees       = checkoutCalculateFees($subtotal);
    $total      = $fees['total_due'];

    $ins = $db->prepare("
        INSERT INTO transactions
            (buyer_id, seller_id, listing_id, quantity, unit_price,
             escrow_fee, shipping_fee, total_due, status, payment_method, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?)
    ");
    $ins->execute([
        $user['id'], $listing['seller_id'], $listing_id,
        $quantity, $unit_price,
        $fees['escrow_fee'], $fees['shipping_fee'], $total,
        $method, $notes,
    ]);
    $primaryId = (int) $db->lastInsertId();

    if (isset($_SESSION['cart'][$listing_id])) {
        unset($_SESSION['cart'][$listing_id]);
    }

    $db->prepare("UPDATE listings SET stock_qty = GREATEST(stock_qty - ?, 0) WHERE id = ?")
       ->execute([$quantity, $listing_id]);

    $itemName = substr($listing['title'], 0, 100);
    $itemDesc = 'DetailHub Order #' . $primaryId . ' — ' . $listing['title'];
}

$transaction_id = $primaryId;

// PayFast sandbox checkout parameters
$merchant_id  = '10049375';
$merchant_key = '18um2jehqepp0';
$sandbox_url  = 'https://sandbox.payfast.co.za/eng/process';

$base = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST']
        . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/';

$return_url = $base . 'payment_return.php?tx=' . $transaction_id . '&result=success';
$cancel_url = $base . 'payment_return.php?tx=' . $transaction_id . '&result=cancel';
$notify_url = $base . 'payment_notify.php';

$pfData = [
    'merchant_id'      => $merchant_id,
    'merchant_key'     => $merchant_key,
    'return_url'       => $return_url,
    'cancel_url'       => $cancel_url,
    'notify_url'       => $notify_url,
    'name_first'       => $user['username'],
    'name_last'        => '',
    'email_address'    => '',
    'm_payment_id'     => (string) $transaction_id,
    'amount'           => number_format($total, 2, '.', ''),
    'item_name'        => $itemName,
    'item_description' => $itemDesc,
];

$signatureStr = '';
foreach ($pfData as $key => $val) {
    if ($val !== '') {
        $signatureStr .= $key . '=' . urlencode(trim($val)) . '&';
    }
}
$signatureStr        = rtrim($signatureStr, '&');
$pfData['signature'] = md5($signatureStr);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>DetailHub — Redirecting to PayFast…</title>
  <link rel="stylesheet" href="css/style.css">
  <style>
    body { display:flex; align-items:center; justify-content:center; min-height:100vh; }
    .redirect-box {
      background:var(--surface); border:1px solid var(--border2);
      border-radius:var(--radius-xl); padding:48px 56px; text-align:center;
      max-width:480px; width:100%;
      box-shadow:var(--shadow-lg);
    }
    .spinner {
      width:48px; height:48px; border:3px solid var(--border2);
      border-top-color:var(--blue-vivid);
      border-radius:50%; animation:spin 0.9s linear infinite; margin:0 auto 24px;
    }
    @keyframes spin { to{ transform:rotate(360deg); } }
  </style>
</head>
<body>
<div class="redirect-box">
  <div class="spinner"></div>
  <div class="display-sm mb-16">Redirecting to PayFast</div>
  <p class="body-md mb-24">
    Securing your payment of <strong style="color:var(--blue-sky);">R <?= number_format($total, 2) ?></strong>
    for <em><?= htmlspecialchars($itemName) ?></em>
  </p>
  <div class="payfast-badge mb-24" style="justify-content:center; width:100%;">
    🔒 SANDBOX MODE — No real money will be charged
  </div>
  <p class="body-sm text-muted">If you are not redirected automatically,
    <a href="#" onclick="document.getElementById('pf-form').submit(); return false;">click here</a>.
  </p>
</div>

<form id="pf-form" method="POST" action="<?= $sandbox_url ?>" style="display:none;">
  <?php foreach ($pfData as $key => $val): ?>
    <input type="hidden" name="<?= htmlspecialchars($key) ?>" value="<?= htmlspecialchars($val) ?>">
  <?php endforeach; ?>
</form>

<script>
  setTimeout(function () {
    document.getElementById('pf-form').submit();
  }, 1500);
</script>
</body>
</html>
