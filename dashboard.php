<?php
// Hide PHP notices/warnings from leaking into HTML
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);
require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/cart_handler.php';
require_once 'includes/helpers.php';

if (!isLoggedIn()) {
    header('Location: index.php?prompt=login');
    exit;
}
requireUserDashboard();

$cartCount = cartGetCount();

$user = currentUser();
$db   = getDB();

// ---- All live listings (browse tab) ----
$listings = $db->query("
    SELECT l.*, u.username AS seller_name
    FROM listings l
    LEFT JOIN users u ON l.user_id = u.id
    ORDER BY l.created_at DESC
")->fetchAll();
$listings = array_values(array_filter(
    array_map('normalizeListingRow', $listings),
    'listingStatusIsLive'
));

// ---- My listings (all statuses for this account) ----
$myListings = $db->prepare("SELECT * FROM listings WHERE user_id = ? ORDER BY created_at DESC");
$myListings->execute([$user['id']]);
$myListings = array_map('normalizeListingRow', $myListings->fetchAll());
$myLiveCount = count(array_filter($myListings, 'listingStatusIsLive'));
$myDraftCount = count($myListings) - $myLiveCount;

// ---- My orders (as buyer) ----
$myOrders = $db->prepare("
    SELECT t.*, l.title AS listing_title, u.username AS seller_name
    FROM transactions t
    JOIN listings l ON t.listing_id = l.id
    JOIN users u ON t.seller_id = u.id
    WHERE t.buyer_id = ?
    ORDER BY t.created_at DESC
");
$myOrders->execute([$user['id']]);
$myOrders = $myOrders->fetchAll();

// ---- My sales (as seller) ----
$mySales = $db->prepare("
    SELECT t.*, l.title AS listing_title, u.username AS buyer_name
    FROM transactions t
    JOIN listings l ON t.listing_id = l.id
    JOIN users u ON t.buyer_id = u.id
    WHERE t.seller_id = ?
    ORDER BY t.created_at DESC
");
$mySales->execute([$user['id']]);
$mySales = $mySales->fetchAll();

// ---- Messages ----
$messages = $db->prepare("
    SELECT m.*, u.username AS sender_name
    FROM messages m
    JOIN users u ON m.sender_id = u.id
    WHERE m.recipient_id = ?
    ORDER BY m.sent_at DESC
");
$messages->execute([$user['id']]);
$messages = $messages->fetchAll();
$unread   = count(array_filter($messages, fn($m) => !$m['is_read']));

// ---- Stats ----
$totalSpent  = array_sum(array_column($myOrders, 'total_due'));
$totalEarned = array_sum(array_column(
    array_filter($mySales, fn($s) => $s['status'] === 'complete'),
    'total_due'
));

// ---- Session flash messages ----
$txSuccess  = $_SESSION['tx_success']      ?? '';
$txError    = $_SESSION['tx_error']        ?? '';
$lstSuccess = $_SESSION['listing_success'] ?? '';
$lstError   = $_SESSION['listing_error']   ?? '';
unset(
    $_SESSION['tx_success'],   $_SESSION['tx_error'],
    $_SESSION['listing_success'], $_SESSION['listing_error']
);

// ---- All other users for messaging (Filtered Scope) ----
$allUsers = $db->prepare("SELECT id, username FROM users WHERE id != ? ORDER BY username");
$allUsers->execute([$user['id']]);
$allUsers = $allUsers->fetchAll();

// ---- Helpers ----
$statusBadge = [
    'pending'    => 'badge-gray',
    'escrow'     => 'badge-bright',
    'dispatched' => 'badge-blue',
    'complete'   => 'badge-green',
    'cancelled'  => 'badge-red',
];
$categories = [
    'WAX_AND_SEALANTS', 'POLISHERS', 'MICROFIBER',
    'CERAMIC_COATINGS', 'WASH_EQUIPMENT', 'LOGISTICS_EQUIPMENT',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>DetailHub — Dashboard</title>
  <link rel="stylesheet" href="css/style.css">
</head>
<body>

<div class="ticker-bar">
  <div class="ticker-track">
    <?php
    $tItems = [
        'VERIFIED_LEDGER' => 'ACTIVE',  'OPERATORS_ONLINE' => '2,412',
        'INVENTORY_HEALTH'=> '99.2%',   'RAPID_DISPATCH'   => 'ENABLED',
        'SECURE_ESCROW'   => 'LIVE',    'ZAR_SETTLEMENT'   => 'ZERO-DAY',
    ];
    for ($i = 0; $i < 2; $i++) {
        foreach ($tItems as $k => $v) {
            echo '<span class="ticker-item">' . $k . '<span>' . $v . '</span></span>';
        }
    }
    ?>
  </div>
</div>

<div class="site-wrap">
<div class="main-layout">

<aside class="sidebar">
  <div class="sidebar-header">
    <div class="sidebar-logo">DETAIL<span>_</span>HUB</div>
    <div class="label" style="margin-top:6px;" id="live-clock">--:--:--</div>
  </div>

  <div class="sidebar-section-label">Navigation</div>
  <ul class="sidebar-nav">
    <li>
      <a href="#" data-tab="home" onclick="showTab('home'); return false;">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
        Home
      </a>
    </li>
    <li>
      <a href="#" data-tab="browse" onclick="showTab('browse'); return false;">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        Browse &amp; Buy
      </a>
    </li>
    <li>
      <a href="cart.php">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
        Cart
        <?php if ($cartCount > 0): ?>
          <span class="nav-badge" id="sidebar-cart-badge"><?= $cartCount ?></span>
        <?php endif; ?>
      </a>
    </li>
    <li>
      <a href="#" data-tab="my-listings" onclick="showTab('my-listings'); return false;">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
        My Listings
      </a>
    </li>
    <li>
      <a href="#" data-tab="orders" onclick="showTab('orders'); return false;">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
        My Orders
      </a>
    </li>
    <li>
      <a href="#" data-tab="sales" onclick="showTab('sales'); return false;">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        My Sales
      </a>
    </li>
    <li>
      <a href="#" data-tab="messages" onclick="showTab('messages'); return false;">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        Messages
        <?php if ($unread > 0): ?>
          <span class="nav-badge"><?= $unread ?></span>
        <?php endif; ?>
      </a>
    </li>
    <li>
      <a href="#" data-tab="profile" onclick="showTab('profile'); return false;">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        My Account
      </a>
    </li>
  </ul>

  <div class="sidebar-footer">
    <div class="topnav-user" style="margin-bottom:10px;">
      <div class="user-avatar"><?= strtoupper(substr($user['username'], 0, 1)) ?></div>
      <div>
        <div class="user-name"><?= htmlspecialchars($user['username']) ?></div>
        <div class="user-role"><?= $user['role'] ?></div>
      </div>
    </div>
    <a href="includes/logout.php" class="btn btn-ghost btn-sm" style="width:100%; justify-content:center;">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" style="width:16px;height:16px;">
        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
        <polyline points="16 17 21 12 16 7"/>
        <line x1="21" y1="12" x2="9" y2="12"/>
      </svg>
      Sign Out
    </a>
  </div>
</aside>

<main class="main-content">

  <?php if ($txSuccess):  ?><div class="alert alert-success"><?= htmlspecialchars($txSuccess)  ?></div><?php endif; ?>
  <?php if ($txError):    ?><div class="alert alert-error"><?=   htmlspecialchars($txError)    ?></div><?php endif; ?>
  <?php if ($lstSuccess): ?><div class="alert alert-success"><?= htmlspecialchars($lstSuccess) ?></div><?php endif; ?>
  <?php if ($lstError):   ?><div class="alert alert-error"><?=   htmlspecialchars($lstError)   ?></div><?php endif; ?>

  <div id="tab-home" class="tab-pane">
    <div class="section-header mb-32">
      <div class="display-md">Welcome back, <?= htmlspecialchars($user['username']) ?></div>
      <p class="section-sub">Here's your detailing operation at a glance.</p>
    </div>

    <div class="stat-grid">
      <div class="stat-card">
        <div class="label">Active Listings</div>
        <div class="stat-num"><?= count(array_filter($myListings, fn($l) => $l['status'] === 'live')) ?></div>
        <div class="label" style="margin-top:4px;">Products live on ledger</div>
      </div>
      <div class="stat-card">
        <div class="label">Open Orders</div>
        <div class="stat-num"><?= count(array_filter($myOrders, fn($o) => in_array($o['status'], ['pending','escrow']))) ?></div>
        <div class="label" style="margin-top:4px;">Awaiting dispatch or receipt</div>
      </div>
      <div class="stat-card highlight">
        <div class="label">Total Spent</div>
        <div class="stat-num">R <?= number_format($totalSpent, 0) ?></div>
        <div class="label" style="margin-top:4px;">Lifetime purchase value</div>
      </div>
      <div class="stat-card highlight">
        <div class="label">Total Earned</div>
        <div class="stat-num">R <?= number_format($totalEarned, 0) ?></div>
        <div class="label" style="margin-top:4px;">Confirmed sales</div>
      </div>
    </div>

    <div class="section-header" style="margin-bottom:20px;">
      <div class="display-sm">Quick Actions</div>
    </div>
    <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:20px; margin-bottom:40px;">
      <div class="card card-pad card-hover" style="cursor:pointer;" onclick="showTab('browse')">
        <div class="quick-icon">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
        </div>
        <div class="heading-md mb-8">Browse &amp; Buy</div>
        <p class="body-sm">Find premium detailing supplies from verified operators.</p>
      </div>
      <div class="card card-pad card-hover" style="cursor:pointer;" onclick="openNewListingModal()">
        <div class="quick-icon">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        </div>
        <div class="heading-md mb-8">Create Listing</div>
        <p class="body-sm">Add your detailing products or equipment to the ledger.</p>
      </div>
      <div class="card card-pad card-hover" style="cursor:pointer;" onclick="showTab('messages')">
        <div class="quick-icon">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        </div>
        <div class="heading-md mb-8">
          Messages
          <?php if ($unread): ?>
            <span class="badge badge-blue" style="font-size:12px; margin-left:6px;"><?= $unread ?></span>
          <?php endif; ?>
        </div>
        <p class="body-sm">Communicate securely with buyers and sellers.</p>
      </div>
    </div>

    <div class="flex-between mb-20">
      <div class="display-sm">Latest on the Ledger</div>
      <button class="btn btn-ghost btn-sm" onclick="showTab('browse')">View All →</button>
    </div>
    <div class="product-grid">
      <?php foreach (array_slice($listings, 0, 3) as $l): ?>
      <div class="product-card" onclick="window.location='product.php?id=<?= (int)$l['id'] ?>'">
        <div class="product-img">
          <?= listingImageHtml(listingImageFromRow($l), $l['title']) ?>
          <?php if ($l['stock_qty'] <= 5 && $l['stock_qty'] > 0): ?>
            <span class="badge badge-amber" style="position:absolute;top:12px;right:12px;">LOW STOCK</span>
          <?php elseif ($l['stock_qty'] > 0): ?>
            <span class="badge badge-green" style="position:absolute;top:12px;right:12px;">IN STOCK</span>
          <?php else: ?>
            <span class="badge badge-red" style="position:absolute;top:12px;right:12px;">SOLD OUT</span>
          <?php endif; ?>
        </div>
        <div class="product-body">
          <div class="product-name"><?= htmlspecialchars($l['title']) ?></div>
          <div class="product-meta"><?= str_replace('_',' ',$l['category']) ?> · <?= htmlspecialchars($l['seller_name']) ?></div>
          <div class="product-footer">
            <div class="product-price">R <?= number_format($l['price'], 2) ?></div>
            <a href="product.php?id=<?= (int)$l['id'] ?>" class="btn btn-ghost btn-sm" onclick="event.stopPropagation()">Details</a>
            <?php if ($l['stock_qty'] > 0 && $l['user_id'] != $user['id']): ?>
              <button class="btn btn-primary btn-sm"
                onclick="event.stopPropagation(); buyNow(<?= (int)$l['id'] ?>, <?= htmlspecialchars(json_encode($l['title']), ENT_QUOTES, 'UTF-8') ?>, <?= (float)$l['price'] ?>, <?= (int)$l['user_id'] ?>)">
                Buy Now
              </button>
            <?php elseif ($l['user_id'] == $user['id']): ?>
              <span class="badge badge-blue">Your Listing</span>
            <?php else: ?>
              <span class="badge badge-gray">Sold Out</span>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div id="tab-browse" class="tab-pane">
    <div class="section-header">
      <div class="display-md">Browse Inventory</div>
      <p class="section-sub">Live listings from all operators. Your own items show a blue &ldquo;Your Listing&rdquo; badge.</p>
    </div>
    <?php if ($myDraftCount > 0): ?>
      <div class="alert alert-info mb-24">
        You have <?= (int) $myDraftCount ?> draft listing<?= $myDraftCount !== 1 ? 's' : '' ?> —
        only <strong>Live</strong> listings appear here. Edit them under <strong>My Listings</strong> and set status to Live.
      </div>
    <?php endif; ?>

    <div style="display:flex; gap:16px; margin-bottom:32px; align-items:center; flex-wrap:wrap;">
      <input type="text" class="form-control" placeholder="Search listings…"
             id="search-input" style="flex:1; min-width:220px;" oninput="filterListings()">
      <select class="form-control" id="cat-filter" style="width:220px;" onchange="filterListings()">
        <option value="">All Categories</option>
        <?php foreach ($categories as $cat): ?>
          <option value="<?= $cat ?>"><?= str_replace('_', ' ', $cat) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="product-grid" id="product-grid">
      <?php foreach ($listings as $l): ?>
      <div class="product-card"
           data-title="<?= strtolower(htmlspecialchars($l['title'])) ?>"
           data-cat="<?= $l['category'] ?>"
           onclick="window.location='product.php?id=<?= (int)$l['id'] ?>'">
        <div class="product-img">
          <?= listingImageHtml(listingImageFromRow($l), $l['title']) ?>
          <span class="badge <?= $l['stock_qty'] > 5 ? 'badge-green' : ($l['stock_qty'] > 0 ? 'badge-amber' : 'badge-red') ?>"
                style="position:absolute;top:12px;right:12px;">
            <?= $l['stock_qty'] > 5 ? 'IN STOCK' : ($l['stock_qty'] > 0 ? 'LOW STOCK' : 'SOLD OUT') ?>
          </span>
        </div>
        <div class="product-body">
          <div class="product-name"><?= htmlspecialchars($l['title']) ?></div>
          <div class="product-meta"><?= str_replace('_',' ',$l['category']) ?> · by <?= htmlspecialchars($l['seller_name']) ?></div>
          <p class="body-sm" style="margin-bottom:14px; min-height:42px;">
            <?= htmlspecialchars(substr($l['description'], 0, 80)) ?>…
          </p>
          <div class="product-footer">
            <div class="product-price">R <?= number_format($l['price'], 2) ?></div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
              <a href="product.php?id=<?= (int)$l['id'] ?>" class="btn btn-ghost btn-sm" onclick="event.stopPropagation()">Details</a>
              <?php if ($l['stock_qty'] > 0 && $l['user_id'] != $user['id']): ?>
                <button class="btn btn-secondary btn-sm"
                  onclick="event.stopPropagation(); addToCartQuick(<?= (int)$l['id'] ?>)">Add to Cart</button>
                <button class="btn btn-primary btn-sm"
                  onclick="event.stopPropagation(); buyNow(<?= (int)$l['id'] ?>, <?= htmlspecialchars(json_encode($l['title']), ENT_QUOTES, 'UTF-8') ?>, <?= (float)$l['price'] ?>, <?= (int)$l['user_id'] ?>)">
                  Buy Now
                </button>
              <?php elseif ($l['user_id'] == $user['id']): ?>
                <span class="badge badge-blue">Your Listing</span>
              <?php else: ?>
                <span class="badge badge-gray">Unavailable</span>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
      <?php if (empty($listings)): ?>
        <p class="body-md" style="grid-column:1/-1; text-align:center; padding:60px 0; color:var(--text3);">
          No listings available yet.
        </p>
      <?php endif; ?>
    </div>
  </div>

  <div id="tab-my-listings" class="tab-pane">
    <div class="flex-between mb-32">
      <div>
        <div class="display-md">My Listings</div>
        <p class="section-sub">
          <?= count($myListings) ?> total
          (<?= (int) $myLiveCount ?> live on Browse, <?= (int) $myDraftCount ?> draft).
          Logged in as <?= htmlspecialchars($user['username']) ?> (user #<?= (int) $user['id'] ?>).
        </p>
      </div>
      <button class="btn btn-primary" onclick="openNewListingModal()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        New Listing
      </button>
    </div>

    <?php if (empty($myListings)): ?>
      <div class="card card-pad text-center" style="padding:60px;">
        <p class="body-md" style="margin-bottom:20px;">You haven't created any listings yet.</p>
        <button class="btn btn-primary" onclick="openNewListingModal()">Create Your First Listing</button>
      </div>
    <?php else: ?>

    <div class="product-grid mb-32" id="my-listings-grid">
      <?php foreach ($myListings as $l): ?>
      <div class="product-card">
        <div class="product-img">
          <?= listingImageHtml(listingImageFromRow($l), $l['title']) ?>
          <span class="badge <?= $l['status'] === 'live' ? 'badge-green' : ($l['status'] === 'draft' ? 'badge-gray' : 'badge-red') ?>"
                style="position:absolute;top:12px;right:12px;">
            <?= strtoupper($l['status']) ?>
          </span>
        </div>
        <div class="product-body">
          <div class="product-name"><?= htmlspecialchars($l['title']) ?></div>
          <div class="product-meta"><?= str_replace('_', ' ', $l['category']) ?> · Stock: <?= (int) $l['stock_qty'] ?></div>
          <div class="product-footer">
            <div class="product-price">R <?= number_format($l['price'], 2) ?></div>
            <button type="button" class="btn btn-ghost btn-sm"
              onclick="editListing(<?= htmlspecialchars(json_encode($l), ENT_QUOTES, 'UTF-8') ?>)">Edit</button>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Product</th><th>Category</th><th>Price</th>
            <th>Stock</th><th>Status</th><th>Created</th><th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($myListings as $l): ?>
          <tr>
            <td>
              <div style="display:flex;align-items:center;gap:12px;">
                <?php $thumb = listingImageFromRow($l); if ($thumb): ?>
                <img src="<?= htmlspecialchars($thumb) ?>" alt="" style="width:48px;height:48px;object-fit:cover;border-radius:6px;">
                <?php endif; ?>
                <div>
                  <strong><?= htmlspecialchars($l['title']) ?></strong><br>
                  <span class="label"><?= htmlspecialchars(substr($l['description'],0,50)) ?>…</span>
                </div>
              </div>
            </td>
            <td><?= str_replace('_',' ',$l['category']) ?></td>
            <td><strong>R <?= number_format($l['price'],2) ?></strong></td>
            <td><?= $l['stock_qty'] ?></td>
            <td>
              <span class="badge <?= $l['status']==='live' ? 'badge-green' : ($l['status']==='draft' ? 'badge-gray' : 'badge-red') ?>">
                <?= strtoupper($l['status']) ?>
              </span>
            </td>
            <td><?= date('d M Y', strtotime($l['created_at'])) ?></td>
            <td>
              <div class="flex gap-8">
                <button class="btn btn-ghost btn-sm"
                  onclick="editListing(<?= htmlspecialchars(json_encode($l), ENT_QUOTES, 'UTF-8') ?>)">Edit</button>
                <form method="POST" action="includes/listing_handler.php"
                      onsubmit="return (typeof window.confirmDelete === 'function' ? window.confirmDelete(this) : confirm('Are you sure you want to delete this listing?'))">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= $l['id'] ?>">
                  <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div id="tab-orders" class="tab-pane">
    <div class="section-header">
      <div class="display-md">My Orders</div>
      <p class="section-sub">Track your purchases and release payments.</p>
    </div>

    <?php if (empty($myOrders)): ?>
      <div class="card card-pad text-center" style="padding:60px;">
        <p class="body-md" style="margin-bottom:20px;">You haven't placed any orders yet.</p>
        <button class="btn btn-primary" onclick="showTab('browse')">Browse Products</button>
      </div>
    <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Product</th><th>Seller</th><th>Total</th><th>Payment</th><th>Status</th><th>Date</th><th>Action</th></tr>
        </thead>
        <tbody>
          <?php foreach ($myOrders as $o): ?>
          <tr>
            <td><strong><?= htmlspecialchars($o['listing_title']) ?></strong></td>
            <td><?= htmlspecialchars($o['seller_name']) ?></td>
            <td><strong>R <?= number_format($o['total_due'],2) ?></strong></td>
            <td><?= htmlspecialchars($o['payment_method'] ?: '—') ?></td>
            <td>
              <span class="badge <?= $statusBadge[$o['status']] ?? 'badge-gray' ?>">
                <?= strtoupper($o['status']) ?>
              </span>
            </td>
            <td><?= date('d M Y', strtotime($o['created_at'])) ?></td>
            <td>
              <?php if ($o['status'] === 'dispatched'): ?>
                <form method="POST" action="includes/transaction_handler.php" style="display:inline;">
                  <input type="hidden" name="action" value="confirm_receipt">
                  <input type="hidden" name="tx_id"  value="<?= $o['id'] ?>">
                  <button type="submit" class="btn btn-primary btn-sm">Confirm Receipt</button>
                </form>
              <?php else: ?>
                <span class="label" style="color:var(--text3);">
                  <?= $o['status'] === 'complete' ? 'Completed' : 'Awaiting dispatch' ?>
                </span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div id="tab-sales" class="tab-pane">
    <div class="section-header">
      <div class="display-md">My Sales</div>
      <p class="section-sub">Orders placed by buyers for your listings.</p>
    </div>

    <?php if (empty($mySales)): ?>
      <div class="card card-pad text-center" style="padding:60px;">
        <p class="body-md" style="margin-bottom:20px;">No sales yet. Create a listing to start selling.</p>
        <button class="btn btn-primary" onclick="openNewListingModal()">Create Listing</button>
      </div>
    <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Product</th><th>Buyer</th><th>Qty</th><th>Total</th><th>Status</th><th>Date</th><th>Notes</th></tr>
        </thead>
        <tbody>
          <?php foreach ($mySales as $s): ?>
          <tr>
            <td><strong><?= htmlspecialchars($s['listing_title']) ?></strong></td>
            <td><?= htmlspecialchars($s['buyer_name']) ?></td>
            <td><?= $s['quantity'] ?></td>
            <td><strong>R <?= number_format($s['total_due'],2) ?></strong></td>
            <td>
              <span class="badge <?= $statusBadge[$s['status']] ?? 'badge-gray' ?>">
                <?= strtoupper($s['status']) ?>
              </span>
            </td>
            <td><?= date('d M Y', strtotime($s['created_at'])) ?></td>
            <td class="body-sm"><?= htmlspecialchars($s['notes'] ?: '—') ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div id="tab-messages" class="tab-pane" style="margin:-40px -48px; height:calc(100vh - 32px);">
    <div class="message-layout">

      <div class="msg-list">
        <div style="padding:20px 20px 12px; border-bottom:1px solid var(--border);">
          <div class="display-sm">Messages</div>
          <div class="label" style="margin-top:4px;"><?= $unread ?> unread</div>
        </div>
        <div style="padding:12px 16px; border-bottom:1px solid var(--border);">
          <button class="btn btn-primary btn-sm btn-full" onclick="document.getElementById('modal-new-message').style.display='flex'">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:15px;height:15px;">
              <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
            </svg>
            New Message
          </button>
        </div>

        <?php foreach ($messages as $msg): ?>
        <div class="msg-item <?= !$msg['is_read'] ? 'active' : '' ?>"
             onclick="if(typeof window.selectThread === 'function') { window.selectThread(this, <?= (int)$msg['sender_id'] ?>, <?= json_encode($msg['sender_name']) ?>, <?= (int)($msg['transaction_id'] ?? 0) ?>) }">
          <div class="msg-avatar"><?= strtoupper(substr($msg['sender_name'],0,1)) ?></div>
          <div style="flex:1; min-width:0;">
            <div class="flex-between mb-8" style="gap:8px;">
              <strong style="font-size:15px; color:var(--text);"><?= htmlspecialchars($msg['sender_name']) ?></strong>
              <span class="label"><?= date('H:i', strtotime($msg['sent_at'])) ?></span>
            </div>
            <div class="msg-preview-text"><?= htmlspecialchars($msg['body']) ?></div>
            <?php if (!$msg['is_read']): ?>
              <span class="badge badge-blue" style="margin-top:6px; font-size:10px;">NEW</span>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
        <?php if (empty($messages)): ?>
          <p class="body-sm" style="padding:24px 20px; color:var(--text3);">No messages yet.</p>
        <?php endif; ?>
      </div>

      <div class="chat-area">
        <div id="chat-placeholder"
             style="flex:1; display:flex; align-items:center; justify-content:center; flex-direction:column; gap:16px; color:var(--text3);">
          <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1">
            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
          </svg>
          <p class="body-md">Select a conversation</p>
        </div>
        <div id="chat-active" style="display:none; flex-direction:column; height:100%;">
          <div class="chat-header">
            <div class="heading-md" id="chat-recipient-name">—</div>
            <div class="label">Secure encrypted channel</div>
          </div>
          <div class="chat-messages" id="chat-messages-body">
            <p class="body-sm text-center" style="color:var(--text3); padding:20px 0;">Start of conversation</p>
          </div>
          <div class="chat-input-area">
            <form method="POST" action="includes/message_handler.php" style="display:flex; gap:12px; flex:1;">
              <input type="hidden" name="recipient_id"   id="msg-recipient-id"   value="">
              <input type="hidden" name="transaction_id" id="msg-transaction-id" value="">
              <input type="text"   name="body" class="form-control"
                     placeholder="Type a message…" required style="flex:1;">
              <button type="submit" class="btn btn-primary">Send</button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div id="tab-profile" class="tab-pane">
    <div class="section-header">
      <div class="display-md">My Account</div>
      <p class="section-sub">Your profile, performance, and account settings.</p>
    </div>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:28px;">
      <div class="card card-pad">
        <div style="display:flex; align-items:center; gap:20px; margin-bottom:28px;">
          <div style="width:72px; height:72px; border-radius:50%;
                      background:linear-gradient(135deg, var(--blue-mid), var(--blue-vivid));
                      display:flex; align-items:center; justify-content:center;
                      font-family:var(--font-display); font-size:32px; color:#fff;">
            <?= strtoupper(substr($user['username'], 0, 1)) ?>
          </div>
          <div>
            <div class="display-sm"><?= htmlspecialchars($user['username']) ?></div>
            <span class="badge <?= isAdmin() ? 'badge-blue' : 'badge-gray' ?>" style="margin-top:8px; display:inline-flex;">
              <?= isAdmin() ? '★ ADMIN' : 'OPERATOR' ?>
            </span>
          </div>
        </div>
        <div style="border-top:1px solid var(--border); padding-top:20px;">
          <div class="order-line"><span class="order-line-key">Role</span><span class="order-line-val"><?= ucfirst($user['role']) ?></span></div>
          <div class="order-line"><span class="order-line-key">Active Listings</span><span class="order-line-val"><?= count(array_filter($myListings, fn($l) => $l['status']==='live')) ?></span></div>
          <div class="order-line"><span class="order-line-key">Total Orders</span><span class="order-line-val"><?= count($myOrders) ?></span></div>
          <div class="order-line"><span class="order-line-key">Total Sales</span><span class="order-line-val"><?= count($mySales) ?></span></div>
          <div class="order-line"><span class="order-line-key">Lifetime Spent</span><span class="order-line-val">R <?= number_format($totalSpent,2) ?></span></div>
          <div class="order-line" style="border-bottom:none;">
            <span class="order-line-key">Lifetime Earned</span>
            <span class="order-line-val">R <?= number_format($totalEarned,2) ?></span>
          </div>
        </div>
      </div>

      <div class="card card-pad">
        <div class="heading-md mb-24">Account Settings</div>
        <div style="background:var(--surface2); border:1px solid var(--border); border-radius:var(--radius); padding:16px; margin-bottom:16px;">
          <div class="label mb-8">Security</div>
          <p class="body-sm">Password management and two-factor authentication settings.</p>
        </div>
        <div style="background:var(--surface2); border:1px solid var(--border); border-radius:var(--radius); padding:16px; margin-bottom:16px;">
          <div class="label mb-8">Verification Tier</div>
          <p class="body-sm">Complete Tier 2 verification to unlock high-volume transactions and professional networking.</p>
          <button class="btn btn-ghost btn-sm" style="margin-top:10px;">Start Verification →</button>
        </div>
        <div style="border:1px solid rgba(224,64,64,0.3); border-radius:var(--radius); padding:16px; background:var(--red-dim);">
          <div class="label mb-8" style="color:var(--red);">Danger Zone</div>
          <p class="body-sm" style="margin-bottom:12px;">Permanently terminate your ledger access and all associated data.</p>
          <a href="includes/logout.php" class="btn btn-danger btn-sm">Sign Out</a>
        </div>
      </div>
    </div>
  </div>

</main>
</div></div><div class="modal-overlay" id="modal-checkout" style="display:none;">
  <div class="modal" style="max-width:660px;">
    <div class="modal-header">
      <div>
        <div class="display-sm" id="co-title">Product Name</div>
        <div style="margin-top:8px; display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
          <span class="badge badge-bright">ESCROW PROTECTED</span>
          <span class="payfast-badge">🔒 Powered by PayFast</span>
        </div>
      </div>
      <button class="modal-close" onclick="closeModal('modal-checkout')">&#x2715;</button>
    </div>

    <form method="POST" action="pay.php" id="checkout-form">
      <input type="hidden" name="listing_id"     id="co-listing-id"    value="">
      <input type="hidden" name="payment_method" id="co-method-input"  value="BANK_TRANSFER">
      <input type="hidden" name="total_display"  id="co-total-input"   value="0.00">
      <input type="hidden"                        id="co-price-raw"     value="0">

      <div class="escrow-box mb-24">
        <div class="heading-sm mb-16" style="display:flex; align-items:center; gap:10px;">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--blue-sky)" stroke-width="2">
            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
          </svg>
          Escrow Protection Protocol
        </div>
        <div class="escrow-step">
          <div class="escrow-num">01</div>
          <div class="escrow-text"><strong>Payment Secured:</strong> Funds held in ledger until delivery confirmed.</div>
        </div>
        <div class="escrow-step">
          <div class="escrow-num">02</div>
          <div class="escrow-text"><strong>Inspection Period:</strong> Funds only release when you confirm receipt.</div>
        </div>
        <div class="escrow-step">
          <div class="escrow-num">03</div>
          <div class="escrow-text"><strong>Auto-Release:</strong> Automatic release 48 hours after delivery.</div>
        </div>
      </div>

      <div class="form-row mb-24">
        <div class="form-group mb-0">
          <label class="form-label">Unit Price</label>
          <div id="co-price-display"
               style="background:var(--surface2); color:var(--blue-sky);
                      font-family:var(--font-display); font-size:28px;
                      padding:13px 16px; border-radius:var(--radius);
                      border:1.5px solid var(--border2);">
            R 0.00
          </div>
        </div>
        <div class="form-group mb-0">
          <label class="form-label">Quantity</label>
          <input type="number" name="quantity" id="co-qty"
                 class="form-control" value="1" min="1" max="99">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Preferred Payment Method</label>
        <div class="payment-grid" id="co-payment-grid">
          <div class="payment-option selected" data-method="BANK_TRANSFER">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="8" width="18" height="12" rx="2"/><path d="M7 8V6a5 5 0 0 1 10 0v2"/></svg>
            Bank Transfer
          </div>
          <div class="payment-option" data-method="CREDIT_DEBIT">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
            Credit / Debit
          </div>
          <div class="payment-option" data-method="MOBILE_PAY">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
            Mobile Pay
          </div>
          <div class="payment-option" data-method="CRYPTO">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            Crypto Ledger
          </div>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Note to Seller (optional)</label>
        <textarea name="notes" class="form-control" rows="2"
                  placeholder="Delivery instructions, special requests…"></textarea>
      </div>

      <div class="card" style="padding:20px; margin-bottom:24px;">
        <div class="label mb-12">Order Summary</div>
        <div class="order-line">
          <span class="order-line-key">Subtotal</span>
          <span class="order-line-val" id="co-subtotal">R 0.00</span>
        </div>
        <div class="order-line">
          <span class="order-line-key">Escrow Fee (1.5%)</span>
          <span class="order-line-val" id="co-escrow">R 0.00</span>
        </div>
        <div class="order-line">
          <span class="order-line-key">Logistics / Shipping</span>
          <span class="order-line-val">R 12.00</span>
        </div>
        <div class="order-line order-total" style="border-bottom:none;">
          <span class="order-line-key">Total Due</span>
          <span class="order-line-val" id="co-total">R 0.00</span>
        </div>
      </div>

      <div style="display:flex; gap:12px;">
        <button type="button" class="btn btn-ghost" onclick="closeModal('modal-checkout')" style="flex:1;">Cancel</button>
        <button type="submit" class="payfast-btn" style="flex:2;">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;">
            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
          </svg>
          Pay Securely with PayFast
        </button>
      </div>
      <p class="label text-center mt-16" style="color:var(--text3);">
        🔒 SANDBOX MODE — Redirects to PayFast test environment. No real money charged.
      </p>
    </form>
  </div>
</div>

<div class="modal-overlay" id="modal-new-listing" style="display:none;">
  <div class="modal">
    <div class="modal-header">
      <div class="display-sm" id="listing-modal-title">Create New Listing</div>
      <button class="modal-close" onclick="closeModal('modal-new-listing')">&#x2715;</button>
    </div>
	<form method="POST" action="includes/listing_handler.php" id="listing-form" enctype="multipart/form-data">
      <input type="hidden" name="action" value="create" id="listing-action">
      <input type="hidden" name="id"     value=""       id="listing-id">
      <div class="form-group">
        <label class="form-label">Product Title</label>
        <input type="text" name="title" id="f-title" class="form-control"
               placeholder="e.g. Ceramic Coating Pro 50ml" required>
    </div>
	  <div class="form-group">
		<label class="form-label">Product Image</label>
		<div id="listing-image-preview" style="margin-bottom:10px;display:none;">
		  <img id="listing-image-img" src="" alt="Current" style="max-height:120px;border-radius:8px;border:1px solid var(--border);">
		</div>
		<input type="file" name="product_image" id="f-image" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif">
		<p class="body-sm" style="color:var(--text3);margin-top:6px;" id="listing-image-hint">
          Upload a product photo (JPG, PNG, WEBP, or GIF). Shown on Browse and product pages.
        </p>
	  </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Category</label>
          <select name="category" id="f-category" class="form-control" required>
            <?php foreach ($categories as $cat): ?>
              <option value="<?= $cat ?>"><?= str_replace('_',' ',$cat) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Price (ZAR)</label>
          <div class="input-prefix-wrap">
            <span class="input-prefix">R</span>
            <input type="number" name="price" id="f-price" class="form-control"
                   placeholder="0.00" step="0.01" min="0.01" required>
          </div>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Stock Quantity</label>
          <input type="number" name="stock_qty" id="f-stock" class="form-control"
                 placeholder="0" min="0" required>
        </div>
        <div class="form-group">
          <label class="form-label">Status</label>
          <select name="status" id="f-status" class="form-control">
            <option value="live">Live</option>
            <option value="draft">Draft</option>
          </select>
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Description</label>
        <textarea name="description" id="f-desc" class="form-control" rows="3"
                  placeholder="Describe specifications, condition, and terms…"></textarea>
      </div>
      <div style="display:flex; gap:12px;">
        <button type="button" class="btn btn-ghost" onclick="closeModal('modal-new-listing')" style="flex:1;">Cancel</button>
        <button type="submit" class="btn btn-primary" style="flex:2;" id="listing-submit-btn">Post Listing</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="modal-new-message" style="display:none;">
  <div class="modal" style="max-width:480px;">
    <div class="modal-header">
      <div class="display-sm">New Message</div>
      <button class="modal-close" onclick="closeModal('modal-new-message')">&#x2715;</button>
    </div>
    <form method="POST" action="includes/message_handler.php">
      <div class="form-group">
        <label class="form-label">Recipient</label>
        <select name="recipient_id" class="form-control" required>
          <option value="">Select operator…</option>
          <?php foreach ($allUsers as $u): ?>
            <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['username']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Message</label>
        <textarea name="body" class="form-control" rows="4"
                  placeholder="Type your message…" required></textarea>
      </div>
      <div style="display:flex; gap:12px;">
        <button type="button" class="btn btn-ghost" onclick="closeModal('modal-new-message')" style="flex:1;">Cancel</button>
        <button type="submit" class="btn btn-primary" style="flex:2;">Send Message</button>
      </div>
    </form>
  </div>
</div>

<script>
// Opens checkout modal and fills order totals for Buy Now
function buyNow(listingId, title, price, sellerId) {
  console.log("buyNow initialization triggered:", listingId, title, price, sellerId);
  
  var modal       = document.getElementById('modal-checkout');
  var inputId     = document.getElementById('co-listing-id');
  var txtTitle    = document.getElementById('co-title');
  var txtPrice    = document.getElementById('co-price-display');
  var rawPrice    = document.getElementById('co-price-raw');
  var inputQty    = document.getElementById('co-qty');
  
  if (modal) {
    if (inputId)  inputId.value = listingId;
    if (txtTitle) txtTitle.textContent = title;
    if (txtPrice) txtPrice.textContent = 'R ' + parseFloat(price).toFixed(2);
    if (rawPrice) rawPrice.value = price;
    if (inputQty) inputQty.value = 1;
    
    if (typeof updateOrderTotal === 'function') {
      updateOrderTotal();
    } else {
      var sub = parseFloat(price);
      var esc = sub * 0.015;
      var tot = sub + esc + 12.00;
      if(document.getElementById('co-subtotal'))   document.getElementById('co-subtotal').textContent = 'R ' + sub.toFixed(2);
      if(document.getElementById('co-escrow'))     document.getElementById('co-escrow').textContent = 'R ' + esc.toFixed(2);
      if(document.getElementById('co-total'))      document.getElementById('co-total').textContent = 'R ' + tot.toFixed(2);
      if(document.getElementById('co-total-input')) document.getElementById('co-total-input').value = tot.toFixed(2);
    }
    
    modal.style.display = 'flex';
  } else {
    alert("Checkout modal container element not found in DOM!");
  }
}

function closeModal(modalId) {
  var target = document.getElementById(modalId);
  if (target) target.style.display = 'none';
}

document.addEventListener('DOMContentLoaded', function() {
  var qtyInput = document.getElementById('co-qty');
  if (qtyInput) {
    qtyInput.addEventListener('input', function() {
      if (typeof window.updateOrderTotal === 'function') {
        window.updateOrderTotal();
      } else {
        var rawPrice = parseFloat(document.getElementById('co-price-raw').value || 0);
        var qty = parseInt(qtyInput.value || 1);
        if (qty < 1) qty = 1;
        var sub = rawPrice * qty;
        var esc = sub * 0.015;
        var tot = sub + esc + 12.00;
        if(document.getElementById('co-subtotal'))   document.getElementById('co-subtotal').textContent = 'R ' + sub.toFixed(2);
        if(document.getElementById('co-escrow'))     document.getElementById('co-escrow').textContent = 'R ' + esc.toFixed(2);
        if(document.getElementById('co-total'))      document.getElementById('co-total').textContent = 'R ' + tot.toFixed(2);
        if(document.getElementById('co-total-input')) document.getElementById('co-total-input').value = tot.toFixed(2);
      }
    });
  }

  var options = document.querySelectorAll('#co-payment-grid .payment-option');
  options.forEach(function(opt) {
    opt.addEventListener('click', function() {
      options.forEach(function(o) { o.classList.remove('selected'); });
      opt.classList.add('selected');
      var input = document.getElementById('co-method-input');
      if (input) input.value = opt.getAttribute('data-method');
    });
  });
});

function openNewListingModal() {
  document.getElementById('listing-modal-title').textContent = 'Create New Listing';
  document.getElementById('listing-action').value = 'create';
  document.getElementById('listing-id').value = '';
  document.getElementById('f-title').value = '';
  document.getElementById('f-category').selectedIndex = 0;
  document.getElementById('f-price').value = '';
  document.getElementById('f-stock').value = '';
  document.getElementById('f-status').value = 'live';
  document.getElementById('f-desc').value = '';
  document.getElementById('f-image').value = '';
  document.getElementById('listing-submit-btn').textContent = 'Post Listing';
  document.getElementById('listing-image-preview').style.display = 'none';
  document.getElementById('listing-image-img').src = '';
  document.getElementById('listing-image-hint').textContent =
    'Upload a product photo (JPG, PNG, WEBP, or GIF). Shown on Browse and product pages.';
  document.getElementById('modal-new-listing').style.display = 'flex';
}

function editListing(listing) {
  document.getElementById('listing-modal-title').textContent  = 'Edit Listing';
  document.getElementById('listing-action').value             = 'update';
  document.getElementById('listing-id').value                 = listing.id;
  document.getElementById('f-title').value                    = listing.title        || '';
  document.getElementById('f-category').value                 = listing.category     || '';
  document.getElementById('f-price').value                    = listing.price        || '';
  document.getElementById('f-stock').value                    = listing.stock_qty    || '';
  document.getElementById('f-status').value                   = listing.status       || 'draft';
  document.getElementById('f-desc').value                     = listing.description  || '';
  document.getElementById('f-image').value                    = '';
  var preview = document.getElementById('listing-image-preview');
  var imgEl   = document.getElementById('listing-image-img');
  var thumb = listing.image_url || listing.image_path || '';
  if (thumb) {
    imgEl.src = thumb;
    preview.style.display = 'block';
  } else {
    preview.style.display = 'none';
    imgEl.src = '';
  }
  document.getElementById('listing-submit-btn').textContent   = 'Save Changes';
  document.getElementById('listing-image-hint').textContent =
    'Choose a new file to replace the image, or leave empty to keep the current photo.';
  document.getElementById('modal-new-listing').style.display  = 'flex';
}

document.getElementById('f-image').addEventListener('change', function () {
  var file = this.files && this.files[0];
  var preview = document.getElementById('listing-image-preview');
  var imgEl = document.getElementById('listing-image-img');
  if (!file) {
    return;
  }
  if (!file.type.match(/^image\//)) {
    alert('Please choose an image file (JPG, PNG, WEBP, or GIF).');
    this.value = '';
    return;
  }
  imgEl.src = URL.createObjectURL(file);
  preview.style.display = 'block';
});

function addToCartQuick(listingId) {
  var data = new FormData();
  data.append('action', 'add');
  data.append('listing_id', listingId);
  data.append('quantity', '1');
  var xhr = new XMLHttpRequest();
  xhr.open('POST', 'includes/cart_handler.php');
  xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
  xhr.onload = function() {
    try {
      var res = JSON.parse(xhr.responseText);
      if (res.success) {
        document.querySelectorAll('#sidebar-cart-badge').forEach(function(el) {
          el.textContent = res.count;
          el.style.display = res.count > 0 ? '' : 'none';
        });
        if (!document.getElementById('sidebar-cart-badge') && res.count > 0) {
          location.reload();
        }
        alert('Added to cart');
      } else if (res.message) {
        alert(res.message);
      }
    } catch (e) {
      alert('Could not add to cart.');
    }
  };
  xhr.send(data);
}

function filterListings() {
  var q   = (document.getElementById('search-input').value || '').toLowerCase();
  var cat = document.getElementById('cat-filter').value;
  document.querySelectorAll('#product-grid .product-card').forEach(function (card) {
    var titleMatch = !q   || (card.dataset.title || '').includes(q);
    var catMatch   = !cat || card.dataset.cat === cat;
    card.style.display = (titleMatch && catMatch) ? '' : 'none';
  });
}

(function () {
  var raw = '';
  try { raw = sessionStorage.getItem('pendingBuy') || ''; } catch (e) {}
  if (!raw) return;

  var data;
  try { data = JSON.parse(raw); } catch (e) { return; }
  sessionStorage.removeItem('pendingBuy');

  if (data) {
    setTimeout(function () {
      if (typeof window.showTab === 'function') window.showTab('browse');
      buyNow(data.listingId, data.title, data.price, data.sellerId);
    }, 350);
  }
})();
</script>

<script src="js/app.js"></script>
</body>
</html>