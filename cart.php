<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/cart_handler.php';
require_once 'includes/helpers.php';
require_once 'includes/checkout.php';

if (!isLoggedIn()) {
    header('Location: index.php?prompt=login');
    exit;
}
requireUserDashboard();

$db = getDB();
$cartItems = cartGetItems($db);
$total = array_sum(array_column($cartItems, 'subtotal'));
$cartFees = !empty($cartItems) ? checkoutCalculateFees($total) : null;
$cartCount = cartGetCount();
$user = currentUser();

$flashSuccess = $_SESSION['cart_success'] ?? '';
$flashError   = $_SESSION['cart_error'] ?? '';
unset($_SESSION['cart_success'], $_SESSION['cart_error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Shopping Cart — DetailHub</title>
  <link rel="stylesheet" href="css/style.css">
</head>
<body>

<div class="ticker-bar">
  <div class="ticker-track">
    <?php for ($i = 0; $i < 2; $i++): ?>
      <span class="ticker-item">VERIFIED_LEDGER<span>ACTIVE</span></span>
      <span class="ticker-item">ESCROW_PROTECTED<span>ALL ORDERS</span></span>
    <?php endfor; ?>
  </div>
</div>

<div class="site-wrap">
<div class="main-layout">

<aside class="sidebar">
  <div class="sidebar-header">
    <div class="sidebar-logo">DETAIL<span>_</span>HUB</div>
  </div>
  <ul class="sidebar-nav">
    <li><a href="dashboard.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg> Dashboard</a></li>
    <li><a href="dashboard.php#browse"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg> Browse</a></li>
    <li><a href="cart.php" class="active"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg> Cart <?php if ($cartCount): ?><span class="nav-badge"><?= $cartCount ?></span><?php endif; ?></a></li>
  </ul>
  <div class="sidebar-footer">
    <a href="includes/logout.php" class="btn btn-ghost btn-sm" style="width:100%;justify-content:center;">Sign Out</a>
  </div>
</aside>

<main class="main-content">
  <div class="section-header mb-32">
    <div class="display-md">Shopping Cart</div>
    <p class="section-sub">Review items before secure PayFast checkout.</p>
  </div>

  <?php if ($flashSuccess): ?><div class="alert alert-success"><?= htmlspecialchars($flashSuccess) ?></div><?php endif; ?>
  <?php if ($flashError): ?><div class="alert alert-error"><?= htmlspecialchars($flashError) ?></div><?php endif; ?>

  <div class="cart-container">
    <?php if (empty($cartItems)): ?>
      <div class="card card-pad text-center" style="padding:60px;">
        <p class="body-md" style="margin-bottom:20px;">Your cart is empty.</p>
        <a href="dashboard.php#browse" class="btn btn-primary">Browse Inventory</a>
      </div>
    <?php else: ?>
      <?php foreach ($cartItems as $item):
        $p = $item['product'];
      ?>
      <div class="cart-item">
        <a href="product.php?id=<?= (int)$p['id'] ?>" class="cart-item-thumb">
          <div class="product-img" style="height:100%;border:none;">
            <?= listingImageHtml(listingImageFromRow($p), $p['title']) ?>
          </div>
        </a>
        <div class="cart-item-info">
          <h3><a href="product.php?id=<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['title']) ?></a></h3>
          <p class="body-sm"><?= htmlspecialchars($p['seller_name']) ?> · R <?= number_format($p['price'], 2) ?> each</p>
        </div>
        <form method="POST" action="includes/cart_handler.php" class="cart-item-qty">
          <input type="hidden" name="action" value="update">
          <input type="hidden" name="listing_id" value="<?= (int)$p['id'] ?>">
          <input type="number" name="qty" value="<?= (int)$item['qty'] ?>" min="1" max="<?= (int)$p['stock_qty'] ?>" class="form-control" style="width:72px;">
          <button type="submit" class="btn btn-ghost btn-sm">Update</button>
        </form>
        <div class="cart-item-subtotal">R <?= number_format($item['subtotal'], 2) ?></div>
        <div class="cart-item-actions">
          <form method="POST" action="includes/cart_handler.php" style="display:inline;">
            <input type="hidden" name="action" value="remove">
            <input type="hidden" name="listing_id" value="<?= (int)$p['id'] ?>">
            <button type="submit" class="btn btn-ghost btn-sm">Remove</button>
          </form>
        </div>
      </div>
      <?php endforeach; ?>

      <div class="cart-summary">
        <div class="cart-total">
          <span>Subtotal (<?= count($cartItems) ?> item<?= count($cartItems) !== 1 ? 's' : '' ?>)</span>
          <strong>R <?= number_format($total, 2) ?></strong>
        </div>
        <div class="order-line" style="margin-top:12px;">
          <span class="order-line-key">Escrow fee (1.5%)</span>
          <span class="order-line-val">R <?= number_format($cartFees['escrow_fee'], 2) ?></span>
        </div>
        <div class="order-line">
          <span class="order-line-key">Shipping</span>
          <span class="order-line-val">R <?= number_format($cartFees['shipping_fee'], 2) ?></span>
        </div>
        <div class="cart-total" style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border);">
          <span>Total due</span>
          <strong style="color:var(--blue-sky);font-size:22px;">R <?= number_format($cartFees['total_due'], 2) ?></strong>
        </div>
        <div style="display:flex;gap:12px;margin-top:20px;flex-wrap:wrap;align-items:center;">
          <form method="POST" action="pay.php">
            <input type="hidden" name="checkout_mode" value="cart">
            <input type="hidden" name="payment_method" value="BANK_TRANSFER">
            <button type="submit" class="btn btn-primary">Checkout — Pay with PayFast</button>
          </form>
          <a href="dashboard.php#browse" class="btn btn-ghost">Continue Shopping</a>
          <form method="POST" action="includes/cart_handler.php">
            <input type="hidden" name="action" value="clear">
            <button type="submit" class="btn btn-ghost">Clear Cart</button>
          </form>
        </div>
      </div>
    <?php endif; ?>
  </div>
</main>
</div>
</div>

</body>
</html>
