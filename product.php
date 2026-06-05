<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/cart_handler.php';
require_once 'includes/helpers.php';

$lid = (int)($_GET['id'] ?? 0);
if ($lid < 1) { header('Location: index.php'); exit; }

$db = getDB();

$stmt = $db->prepare("
    SELECT l.*, u.username AS seller_name, u.id AS seller_id,
           u.created_at AS seller_since,
           (SELECT COUNT(*) FROM listings WHERE user_id=u.id AND status='live') AS seller_listings,
           (SELECT COUNT(*) FROM transactions WHERE seller_id=u.id AND status='complete') AS seller_sales
    FROM listings l
    JOIN users u ON l.user_id = u.id
    WHERE l.id = ?
    LIMIT 1
");
$stmt->execute([$lid]);
$product = $stmt->fetch();
if ($product) {
    $product = normalizeListingRow($product);
}

if (!$product) { header('Location: index.php'); exit; }

// Related listings (same category, exclude current)
$rel = $db->prepare("
    SELECT l.*, u.username AS seller_name
    FROM listings l JOIN users u ON l.user_id=u.id
    WHERE l.category=? AND l.id!=? AND l.status='live'
    ORDER BY RAND() LIMIT 4
");
$rel->execute([$product['category'], $lid]);
$related = $rel->fetchAll();

$cartCount = cartGetCount($db);
$isOwner   = isLoggedIn() && (int)currentUser()['id'] === (int)$product['seller_id'];

$cartSuccess = $_SESSION['cart_success'] ?? '';
$cartError   = $_SESSION['cart_error']   ?? '';
unset($_SESSION['cart_success'], $_SESSION['cart_error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($product['title']) ?> — DetailHub</title>
  <link rel="stylesheet" href="css/style.css">
  <style>
    /* ---- Product detail layout ---- */
    .pd-wrap {
      max-width: 1200px; margin: 0 auto; padding: 40px 48px;
    }
    .pd-breadcrumb {
      display: flex; align-items: center; gap: 8px;
      font-family: var(--font-mono); font-size: 12px; color: var(--text3);
      margin-bottom: 32px;
    }
    .pd-breadcrumb a { color: var(--text3); transition: color 0.15s; }
    .pd-breadcrumb a:hover { color: var(--blue-sky); }
    .pd-breadcrumb span { color: var(--text4); }

    .pd-grid {
      display: grid; grid-template-columns: 1fr 1fr; gap: 56px;
      margin-bottom: 64px;
    }
    @media (max-width: 900px) { .pd-grid { grid-template-columns: 1fr; } }

    /* Left: image area */
    .pd-image-main {
      background: var(--surface2); border: 1px solid var(--border);
      border-radius: var(--radius-lg); height: 380px;
      display: flex; align-items: center; justify-content: center;
      position: relative; overflow: hidden;
    }
    .pd-image-main::after {
      content: ''; position: absolute; inset: 0;
      background: linear-gradient(135deg, transparent 50%, rgba(26,127,255,0.08));
    }
    .pd-image-main svg { width: 80px; height: 80px; color: var(--text4); }
    .pd-stock-badge {
      position: absolute; top: 16px; right: 16px; z-index: 2;
    }

    /* Right: info area */
    .pd-category {
      font-family: var(--font-mono); font-size: 11px; letter-spacing: 0.16em;
      text-transform: uppercase; color: var(--text3); margin-bottom: 10px;
    }
    .pd-title {
      font-family: var(--font-display); font-size: 44px; letter-spacing: 0.04em;
      color: var(--text); line-height: 1; margin-bottom: 16px;
    }
    .pd-price {
      font-family: var(--font-display); font-size: 52px; letter-spacing: 0.03em;
      color: var(--blue-sky); line-height: 1; margin-bottom: 8px;
    }
    .pd-price-sub {
      font-family: var(--font-mono); font-size: 11px; color: var(--text3);
      letter-spacing: 0.1em; margin-bottom: 24px;
    }

    .pd-desc {
      font-size: 16px; color: var(--text2); line-height: 1.75;
      padding: 20px 0; border-top: 1px solid var(--border);
      border-bottom: 1px solid var(--border); margin-bottom: 24px;
    }

    /* Qty stepper */
    .qty-row { display: flex; align-items: center; gap: 12px; margin-bottom: 20px; }
    .qty-label { font-family: var(--font-mono); font-size: 11px; color: var(--text3); letter-spacing: 0.12em; text-transform: uppercase; }
    .qty-stepper {
      display: flex; align-items: center;
      background: var(--surface); border: 1.5px solid var(--border);
      border-radius: var(--radius); overflow: hidden;
    }
    .qty-btn {
      width: 40px; height: 44px; background: none; border: none;
      color: var(--text2); font-size: 20px; cursor: pointer;
      display: flex; align-items: center; justify-content: center;
      transition: background 0.12s, color 0.12s;
    }
    .qty-btn:hover { background: var(--surface2); color: var(--text); }
    .qty-input {
      width: 56px; text-align: center; background: none; border: none;
      color: var(--text); font-family: var(--font-mono); font-size: 16px;
      outline: none; padding: 0;
    }
    /* Hide browser number arrows */
    .qty-input::-webkit-outer-spin-button,
    .qty-input::-webkit-inner-spin-button { -webkit-appearance: none; }
    .qty-input[type=number] { -moz-appearance: textfield; }

    .pd-actions { display: flex; gap: 12px; margin-bottom: 24px; }
    .pd-actions .btn { flex: 1; }

    /* Seller card */
    .seller-card {
      background: var(--surface); border: 1px solid var(--border);
      border-radius: var(--radius-lg); padding: 20px; margin-top: 16px;
    }
    .seller-av {
      width: 44px; height: 44px; border-radius: 50%;
      background: linear-gradient(135deg, var(--blue-mid), var(--blue-vivid));
      display: flex; align-items: center; justify-content: center;
      font-family: var(--font-display); font-size: 20px; color: #fff;
      flex-shrink: 0;
    }
    .seller-stat { text-align: center; }
    .seller-stat .num { font-family: var(--font-display); font-size: 26px; color: var(--text); }
    .seller-stat .lbl { font-family: var(--font-mono); font-size: 10px; color: var(--text3); letter-spacing: 0.1em; text-transform: uppercase; margin-top: 2px; }

    /* Related section */
    .related-grid { display: grid; grid-template-columns: repeat(4,1fr); gap: 20px; }
    @media (max-width: 1100px) { .related-grid { grid-template-columns: repeat(2,1fr); } }

    /* Top nav for product page */
    .prod-nav {
      background: var(--bg2); border-bottom: 1px solid var(--border);
      padding: 0 48px; height: 64px;
      display: flex; align-items: center; justify-content: space-between;
      position: sticky; top: 0; z-index: 100;
    }
    .prod-logo {
      font-family: var(--font-display); font-size: 22px;
      letter-spacing: 0.1em; color: var(--text);
    }
    .prod-logo span { color: var(--blue-vivid); }

    .cart-icon-btn {
      position: relative; background: var(--surface); border: 1px solid var(--border);
      border-radius: var(--radius-lg); padding: 8px 16px;
      display: flex; align-items: center; gap: 8px;
      color: var(--text2); font-size: 15px; cursor: pointer;
      transition: all 0.15s; text-decoration: none;
    }
    .cart-icon-btn:hover { border-color: var(--blue-vivid); color: var(--blue-sky); }
    .cart-count-badge {
      background: var(--blue-vivid); color: #fff;
      font-family: var(--font-mono); font-size: 11px; font-weight: 700;
      width: 20px; height: 20px; border-radius: 50%;
      display: flex; align-items: center; justify-content: center;
    }
  </style>
</head>
<body>
<nav class="prod-nav">
  <a href="<?= isLoggedIn() ? (isAdmin() ? 'admin/admdashboard.php' : 'dashboard.php') : 'index.php' ?>" class="prod-logo">
    DETAIL<span>_</span>HUB
  </a>
  <div style="display:flex; align-items:center; gap:12px;">
    <?php if (isLoggedIn()): ?>
      <a href="<?= isAdmin() ? 'admin/admdashboard.php' : 'dashboard.php' ?>" class="btn btn-ghost btn-sm">Dashboard</a>
    <?php else: ?>
      <a href="index.php" class="btn btn-ghost btn-sm">Browse All</a>
    <?php endif; ?>
    <a href="cart.php" class="cart-icon-btn">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
        <circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/>
        <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
      </svg>
      Cart
      <span class="cart-count-badge" id="cart-badge"><?= $cartCount ?></span>
    </a>
  </div>
</nav>

<div class="ticker-bar">
  <div class="ticker-track">
    <?php for($i=0;$i<3;$i++): ?>
      <span class="ticker-item">VERIFIED_LEDGER<span>ACTIVE</span></span>
      <span class="ticker-item">ESCROW_PROTECTED<span>ALL ORDERS</span></span>
      <span class="ticker-item">ZAR_SETTLEMENT<span>ZERO-DAY</span></span>
    <?php endfor; ?>
  </div>
</div>

<div class="pd-wrap">

  <?php if ($cartSuccess): ?>
    <div class="alert alert-success"><?= htmlspecialchars($cartSuccess) ?></div>
  <?php endif; ?>
  <?php if ($cartError): ?>
    <div class="alert alert-error"><?= htmlspecialchars($cartError) ?></div>
  <?php endif; ?>

  <div class="pd-breadcrumb">
    <a href="<?= isLoggedIn() ? (isAdmin() ? 'admin/admdashboard.php' : 'dashboard.php') : 'index.php' ?>">Home</a>
    <span>/</span>
    <a href="<?= isLoggedIn() && !isAdmin() ? 'dashboard.php#browse' : 'index.php#browse-anchor' ?>">Browse</a>
    <span>/</span>
    <span style="color:var(--text2);"><?= htmlspecialchars($product['title']) ?></span>
  </div>

  <div class="pd-grid">

    <div>
      <div class="pd-image-main">
        <?= listingImageHtml(listingImageFromRow($product), $product['title']) ?>
        <div class="pd-stock-badge">
          <?php if ($product['stock_qty'] > 10): ?>
            <span class="badge badge-green">IN STOCK</span>
          <?php elseif ($product['stock_qty'] > 0): ?>
            <span class="badge badge-amber">LOW STOCK — <?= $product['stock_qty'] ?> LEFT</span>
          <?php else: ?>
            <span class="badge badge-red">SOLD OUT</span>
          <?php endif; ?>
        </div>
      </div>

      <div class="seller-card">
        <div style="display:flex; align-items:center; gap:14px; margin-bottom:16px;">
          <div class="seller-av"><?= strtoupper(substr($product['seller_name'],0,1)) ?></div>
          <div>
            <div style="font-weight:600; font-size:16px; color:var(--text);">
              <?= htmlspecialchars($product['seller_name']) ?>
            </div>
            <div class="label" style="margin-top:2px;">
              Member since <?= date('M Y', strtotime($product['seller_since'])) ?>
            </div>
          </div>
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px; padding-top:14px; border-top:1px solid var(--border);">
          <div class="seller-stat">
            <div class="num"><?= $product['seller_listings'] ?></div>
            <div class="lbl">Active Listings</div>
          </div>
          <div class="seller-stat">
            <div class="num"><?= $product['seller_sales'] ?></div>
            <div class="lbl">Completed Sales</div>
          </div>
        </div>
      </div>
    </div>

    <div>
      <div class="pd-category"><?= str_replace('_',' ',$product['category']) ?></div>
      <h1 class="pd-title"><?= htmlspecialchars($product['title']) ?></h1>

      <div class="pd-price">R <?= number_format($product['price'],2) ?></div>
      <div class="pd-price-sub">ZAR · Escrow protected · Free price negotiation via messages</div>

      <div class="pd-desc">
        <?= nl2br(htmlspecialchars($product['description'] ?: 'No description provided.')) ?>
      </div>

      <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:24px;">
        <div style="background:var(--surface); border:1px solid var(--border); border-radius:var(--radius); padding:14px;">
          <div class="label" style="margin-bottom:4px;">Category</div>
          <div style="font-size:15px; color:var(--text);"><?= str_replace('_',' ',$product['category']) ?></div>
        </div>
        <div style="background:var(--surface); border:1px solid var(--border); border-radius:var(--radius); padding:14px;">
          <div class="label" style="margin-bottom:4px;">Stock Available</div>
          <div style="font-size:15px; color:var(--text);"><?= $product['stock_qty'] > 0 ? $product['stock_qty'] . ' units' : 'Out of stock' ?></div>
        </div>
        <div style="background:var(--surface); border:1px solid var(--border); border-radius:var(--radius); padding:14px;">
          <div class="label" style="margin-bottom:4px;">Listed By</div>
          <div style="font-size:15px; color:var(--text);"><?= htmlspecialchars($product['seller_name']) ?></div>
        </div>
        <div style="background:var(--surface); border:1px solid var(--border); border-radius:var(--radius); padding:14px;">
          <div class="label" style="margin-bottom:4px;">Listed On</div>
          <div style="font-size:15px; color:var(--text);"><?= date('d M Y', strtotime($product['created_at'])) ?></div>
        </div>
      </div>

      <?php if ($product['stock_qty'] > 0 && !$isOwner): ?>
      <div class="qty-row">
        <span class="qty-label">Quantity</span>
        <div class="qty-stepper">
          <button class="qty-btn" onclick="changeQty(-1)">−</button>
          <input type="number" id="qty-select" class="qty-input" value="1"
                 min="1" max="<?= $product['stock_qty'] ?>">
          <button class="qty-btn" onclick="changeQty(1)">+</button>
        </div>
        <span style="font-size:13px; color:var(--text3);">
          Max <?= $product['stock_qty'] ?> available
        </span>
      </div>

      <div class="pd-actions">
        <div id="atc-form">
          <input type="hidden" id="atc-action" value="add">
          <input type="hidden" id="atc-listing-id" value="<?= $product['id'] ?>">
          <input type="hidden" id="atc-qty" value="1">
          <button type="button" id="atc-btn" class="btn btn-secondary btn-lg" style="width:100%;">
            <span id="atc-btn-icon">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:6px;">
                <circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/>
                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
              </svg>
            </span>
            <span id="atc-btn-label">Add to Cart</span>
          </button>
        </div>
        <p id="atc-feedback" class="body-sm" style="display:none;margin-top:10px;color:var(--green);text-align:center;"></p>
        <button type="button" class="btn btn-primary btn-lg" onclick="buyNowFromProduct()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M5 12h14M12 5l7 7-7 7"/>
          </svg>
          Buy Now
        </button>
      </div>

      <a href="<?= isLoggedIn() ? 'cart.php' : 'index.php?prompt=login&next=' . urlencode('product.php?id=' . $lid) ?>"
         class="btn btn-ghost btn-full" style="justify-content:center;">
        View Cart
        <span class="nav-badge" id="cart-badge-inline"><?= $cartCount ?></span>
      </a>

      <?php elseif ($isOwner): ?>
        <div class="alert alert-info">This is your listing.</div>
        <a href="dashboard.php#my-listings" class="btn btn-ghost btn-full" style="justify-content:center;">Manage My Listings →</a>
      <?php else: ?>
        <div class="alert alert-error">This product is currently out of stock.</div>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!empty($related)): ?>
  <div style="margin-bottom:48px;">
    <div style="display:flex; justify-content:space-between; align-items:baseline; margin-bottom:24px;">
      <div style="font-family:var(--font-display); font-size:32px; letter-spacing:0.04em; color:var(--text);">
        RELATED PRODUCTS
      </div>
      <a href="<?= isLoggedIn() ? 'dashboard.php#browse' : 'index.php#browse-anchor' ?>"
         style="font-family:var(--font-mono); font-size:12px; color:var(--text3);">
        VIEW ALL →
      </a>
    </div>
    <div class="related-grid">
      <?php foreach ($related as $r): ?>
      <a href="product.php?id=<?= $r['id'] ?>" class="product-card" style="text-decoration:none;">
        <div class="product-img" style="height:140px;">
          <?= listingImageHtml(listingImageFromRow($r), $r['title']) ?>
          <span class="badge <?= $r['stock_qty']>5?'badge-green':($r['stock_qty']>0?'badge-amber':'badge-red') ?>"
                style="position:absolute;top:10px;right:10px;font-size:10px;">
            <?= $r['stock_qty']>5?'IN STOCK':($r['stock_qty']>0?'LOW STOCK':'SOLD OUT') ?>
          </span>
        </div>
        <div class="product-body" style="padding:16px 18px;">
          <div class="product-name" style="font-size:18px;"><?= htmlspecialchars($r['title']) ?></div>
          <div class="product-meta"><?= htmlspecialchars($r['seller_name']) ?></div>
          <div class="product-price" style="font-size:24px;">R <?= number_format($r['price'],2) ?></div>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

</div>

<?php if (isLoggedIn()): ?>
<div class="modal-overlay" id="modal-checkout" style="display:none;">
  <div class="modal" style="max-width:600px;">
    <div class="modal-header">
      <div>
        <div class="display-sm" id="co-title">Product</div>
        <div style="margin-top:8px;">
          <span class="badge badge-bright">ESCROW PROTECTED</span>
          <span class="payfast-badge" style="margin-left:8px;">🔒 PayFast</span>
        </div>
      </div>
      <button class="modal-close" onclick="document.getElementById('modal-checkout').style.display='none'">&#x2715;</button>
    </div>
    <form method="POST" action="pay.php">
      <input type="hidden" name="listing_id"     id="co-listing-id"   value="">
      <input type="hidden" name="payment_method" id="co-method-input" value="BANK_TRANSFER">
      <input type="hidden" name="total_display"  id="co-total-input"  value="0.00">
      <input type="hidden"                        id="co-price-raw"    value="0">
      <div class="form-row mb-24">
        <div class="form-group mb-0">
          <label class="form-label">Unit Price</label>
          <div id="co-price-display"
               style="background:var(--surface2);color:var(--blue-sky);font-family:var(--font-display);font-size:26px;padding:13px 16px;border-radius:var(--radius);border:1.5px solid var(--border2);">
            R 0.00
          </div>
        </div>
        <div class="form-group mb-0">
          <label class="form-label">Quantity</label>
          <input type="number" name="quantity" id="co-qty" class="form-control" value="1" min="1" max="99">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Note to Seller (optional)</label>
        <textarea name="notes" class="form-control" rows="2" placeholder="Delivery instructions…"></textarea>
      </div>
      <div class="card" style="padding:20px;margin-bottom:20px;">
        <div class="label mb-12">Order Summary</div>
        <div class="order-line"><span class="order-line-key">Subtotal</span><span class="order-line-val" id="co-subtotal">R 0.00</span></div>
        <div class="order-line"><span class="order-line-key">Escrow Fee (1.5%)</span><span class="order-line-val" id="co-escrow">R 0.00</span></div>
        <div class="order-line"><span class="order-line-key">Shipping</span><span class="order-line-val">R 12.00</span></div>
        <div class="order-line order-total" style="border-bottom:none;">
          <span class="order-line-key">Total Due</span>
          <span class="order-line-val" id="co-total">R 0.00</span>
        </div>
      </div>
      <div style="display:flex;gap:12px;">
        <button type="button" class="btn btn-ghost"
                onclick="document.getElementById('modal-checkout').style.display='none'"
                style="flex:1;">Cancel</button>
        <button type="submit" class="payfast-btn" style="flex:2;">Pay Securely with PayFast</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script src="js/app.js"></script>
<script>
var maxQty = <?= $product['stock_qty'] ?>;
var isUserLoggedIn = <?= isLoggedIn() ? 'true' : 'false' ?>;
var productPageId = <?= (int) $product['id'] ?>;

function redirectGuestToLogin(intent) {
  var qty = parseInt(document.getElementById('qty-select').value, 10) || 1;
  window.location.href = 'includes/guest_cart_gate.php?listing_id=' + productPageId
    + '&quantity=' + qty + '&intent=' + intent;
}

function changeQty(delta) {
  var el  = document.getElementById('qty-select');
  var val = parseInt(el.value) || 1;
  val = Math.max(1, Math.min(maxQty, val + delta));
  el.value = val;
}

var atcBtnDefaultLabel = 'Add to Cart';
var atcResetTimer = null;

function setAddToCartFeedback(message, isError) {
  var btn = document.getElementById('atc-btn');
  var label = document.getElementById('atc-btn-label');
  var icon = document.getElementById('atc-btn-icon');
  var feedback = document.getElementById('atc-feedback');

  if (label) {
    label.textContent = message;
  }
  if (icon) {
    icon.style.display = isError ? '' : 'none';
  }
  if (btn) {
    btn.classList.toggle('btn-secondary', !isError && message === atcBtnDefaultLabel);
    btn.classList.toggle('btn-primary', !isError && message !== atcBtnDefaultLabel);
  }
  if (feedback) {
    if (!isError && message !== atcBtnDefaultLabel) {
      feedback.textContent = message;
      feedback.style.display = 'block';
      feedback.style.color = 'var(--green, #22c55e)';
    } else if (isError) {
      feedback.textContent = message;
      feedback.style.display = 'block';
      feedback.style.color = 'var(--red, #ef4444)';
    } else {
      feedback.style.display = 'none';
    }
  }
}

function resetAddToCartButton(delayMs) {
  if (atcResetTimer) {
    clearTimeout(atcResetTimer);
  }
  atcResetTimer = setTimeout(function () {
    setAddToCartFeedback(atcBtnDefaultLabel, false);
    atcResetTimer = null;
  }, delayMs || 2500);
}

function parseCartJsonResponse(text) {
  var raw = (text || '').replace(/^\uFEFF/, '').trim();
  var start = raw.indexOf('{');
  var end = raw.lastIndexOf('}');
  if (start === -1 || end === -1) {
    return null;
  }
  try {
    return JSON.parse(raw.slice(start, end + 1));
  } catch (e) {
    return null;
  }
}

function submitAddToCart() {
  if (!isUserLoggedIn) {
    redirectGuestToLogin('add');
    return;
  }

  var qty = parseInt(document.getElementById('qty-select').value, 10) || 1;
  var qtyInput = document.getElementById('atc-qty');
  if (qtyInput) {
    qtyInput.value = qty;
  }

  var btn = document.getElementById('atc-btn');
  var listingId = document.getElementById('atc-listing-id').value;

  if (btn) {
    btn.disabled = true;
  }
  setAddToCartFeedback('Adding…', false);

  var body = new URLSearchParams();
  body.set('action', 'add');
  body.set('ajax', '1');
  body.set('listing_id', listingId);
  body.set('quantity', String(qty));

  fetch('includes/cart_handler.php', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
      'X-Requested-With': 'XMLHttpRequest',
      'Accept': 'application/json'
    },
    body: body.toString(),
    credentials: 'same-origin'
  })
    .then(function (response) {
      return response.text().then(function (text) {
        return { ok: response.ok, text: text };
      });
    })
    .then(function (result) {
      if (btn) {
        btn.disabled = false;
      }
      var res = parseCartJsonResponse(result.text);
      if (!res) {
        setAddToCartFeedback('Could not add to cart. Please try again.', true);
        return;
      }
      if (res.success) {
        document.querySelectorAll('#cart-badge, #cart-badge-inline, #sidebar-cart-badge').forEach(function (el) {
          el.textContent = res.count;
        });
        var badge = document.getElementById('cart-badge');
        if (badge) {
          badge.style.transform = 'scale(1.4)';
          setTimeout(function () { badge.style.transform = 'scale(1)'; }, 300);
        }
        setAddToCartFeedback('Added to cart!', false);
        showToast('Added to cart!');
        resetAddToCartButton(2500);
      } else {
        setAddToCartFeedback(res.message || 'Could not add to cart', true);
        showToast(res.message || 'Could not add to cart');
        resetAddToCartButton(3000);
      }
    })
    .catch(function () {
      if (btn) {
        btn.disabled = false;
      }
      setAddToCartFeedback('Network error. Please try again.', true);
      resetAddToCartButton(3000);
    });
}

document.addEventListener('DOMContentLoaded', function () {
  var atcBtn = document.getElementById('atc-btn');
  if (atcBtn) {
    atcBtn.addEventListener('click', function (e) {
      e.preventDefault();
      submitAddToCart();
    });
  }
  var qtySelect = document.getElementById('qty-select');
  if (qtySelect) {
    qtySelect.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        submitAddToCart();
      }
    });
  }
});

function showToast(msg) {
  var t = document.createElement('div');
  t.textContent = msg;
  t.style.cssText = 'position:fixed;bottom:32px;right:32px;background:var(--blue-vivid);color:#fff;' +
    'padding:12px 24px;border-radius:8px;font-family:var(--font-mono);font-size:14px;' +
    'z-index:9999;animation:toastIn 0.3s ease;box-shadow:0 4px 20px rgba(26,127,255,0.4);';
  document.body.appendChild(t);
  setTimeout(function() {
    t.style.opacity = '0'; t.style.transition = 'opacity 0.4s';
    setTimeout(function() { t.remove(); }, 400);
  }, 2500);
}

// Buy Now — guests sign in first; signed-in users go straight to PayFast checkout
function buyNowFromProduct() {
  if (!isUserLoggedIn) {
    redirectGuestToLogin('buy_now');
    return;
  }
  var qty = parseInt(document.getElementById('qty-select').value, 10) || 1;
  var form = document.createElement('form');
  form.method = 'POST';
  form.action = 'pay.php';
  var fields = {
    listing_id: String(productPageId),
    quantity: String(qty),
    payment_method: 'BANK_TRANSFER'
  };
  Object.keys(fields).forEach(function (name) {
    var input = document.createElement('input');
    input.type = 'hidden';
    input.name = name;
    input.value = fields[name];
    form.appendChild(input);
  });
  document.body.appendChild(form);
  form.submit();
}
</script>
<style>
@keyframes toastIn { from{opacity:0;transform:translateY(10px)} to{opacity:1;transform:translateY(0)} }
</style>
</body>
</html>