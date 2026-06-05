<?php

require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/helpers.php';

// Already logged in — send to role-appropriate home
if (isLoggedIn()) {
    redirectIfLoggedIn();
}

// Flash messages
$loginError  = $_SESSION['login_error']    ?? '';
$regError    = $_SESSION['register_error'] ?? '';
$regSuccess  = $_SESSION['register_success'] ?? '';
unset($_SESSION['login_error'], $_SESSION['register_error'], $_SESSION['register_success']);

// Open login modal automatically if ?prompt=login is set
// (e.g. after clicking Buy Now while logged out)
$promptLogin = isset($_GET['prompt']) && $_GET['prompt'] === 'login';
$nextUrl     = htmlspecialchars($_GET['next'] ?? '', ENT_QUOTES);

// Load public listings so the page is useful before login
$db       = getDB();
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

$categories = ['WAX_AND_SEALANTS','POLISHERS','MICROFIBER',
               'CERAMIC_COATINGS','WASH_EQUIPMENT','LOGISTICS_EQUIPMENT'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>DetailHub — SA's Premier Detailing Marketplace</title>
  <link rel="stylesheet" href="css/style.css">
  <style>
    /* ---- Public page extras ---- */
    .pub-nav {
      position: sticky; top: 0; z-index: 200;
      background: var(--bg2); border-bottom: 1px solid var(--border);
      height: 64px; display: flex; align-items: center;
      padding: 0 48px; gap: 24px;
    }
    .pub-logo {
      font-family: var(--font-display); font-size: 26px;
      letter-spacing: 0.1em; color: var(--text); margin-right: auto;
    }
    .pub-logo span { color: var(--blue-vivid); }
    .hero {
      padding: 80px 48px 64px;
      background: linear-gradient(160deg, var(--bg2) 0%, var(--bg3) 60%, var(--bg) 100%);
      border-bottom: 1px solid var(--border);
      position: relative; overflow: hidden;
    }
    .hero::before {
      content: ''; position: absolute; top: -120px; right: -120px;
      width: 600px; height: 600px; border-radius: 50%;
      background: radial-gradient(circle, rgba(26,127,255,0.09) 0%, transparent 70%);
      pointer-events: none;
    }
    .hero-tag {
      display: inline-flex; align-items: center; gap: 8px;
      background: var(--blue-dim); border: 1px solid var(--blue-border);
      border-radius: 20px; padding: 6px 16px;
      font-family: var(--font-mono); font-size: 12px; color: var(--blue-sky);
      letter-spacing: 0.12em; margin-bottom: 28px;
    }
    .hero-tag::before {
      content: ''; width: 7px; height: 7px; border-radius: 50%;
      background: var(--blue-vivid); animation: pulse 2s infinite;
    }
    @keyframes pulse { 0%,100%{opacity:1} 50%{opacity:0.4} }
    .hero h1 {
      font-family: var(--font-display); font-size: 72px;
      letter-spacing: 0.04em; line-height: 0.95;
      color: var(--text); margin-bottom: 20px;
    }
    .hero h1 span { color: var(--blue-vivid); }
    .hero p { font-size: 20px; color: var(--text2); max-width: 560px; margin-bottom: 40px; line-height: 1.6; }
    .hero-cta { display: flex; gap: 14px; flex-wrap: wrap; }
    .stats-bar {
      display: flex; gap: 0; border-bottom: 1px solid var(--border);
      background: var(--surface);
    }
    .stat-item {
      flex: 1; padding: 20px 32px; border-right: 1px solid var(--border);
      text-align: center;
    }
    .stat-item:last-child { border-right: none; }
    .stat-item .num { font-family: var(--font-display); font-size: 36px; color: var(--blue-sky); }
    .stat-item .lbl { font-family: var(--font-mono); font-size: 11px; color: var(--text3); letter-spacing: 0.12em; text-transform: uppercase; margin-top: 4px; }
    .browse-section { padding: 48px 48px; }
    .pub-filter-row { display: flex; gap: 16px; margin-bottom: 32px; flex-wrap: wrap; }

    /* Login modal */
    .login-modal-box {
      background: var(--surface); border: 1px solid var(--border2);
      border-radius: var(--radius-xl); padding: 44px 40px;
      max-width: 480px; width: 100%;
      box-shadow: var(--shadow-lg);
    }
    .login-tabs { display:flex; gap:0; margin-bottom:28px; border:1px solid var(--border); border-radius:var(--radius); overflow:hidden; }
    .login-tab {
      flex:1; padding:12px; background:none; border:none; cursor:pointer;
      font-family:var(--font-body); font-size:15px; font-weight:500; color:var(--text3);
      transition:all 0.15s;
    }
    .login-tab.active { background:linear-gradient(135deg,var(--blue-mid),var(--blue-vivid)); color:#fff; font-weight:600; }
    .login-tab:not(.active):hover { background:var(--surface2); color:var(--text); }
  </style>
</head>
<body>

<nav class="pub-nav">
  <div class="pub-logo">DETAIL<span>_</span>HUB</div>
  <div class="ticker-bar" style="flex:1;border:none;background:transparent;padding:0;">
    <div class="ticker-track" style="font-size:11px;">
      <?php for($i=0;$i<2;$i++): foreach(['VERIFIED_LEDGER'=>'ACTIVE','OPERATORS_ONLINE'=>'2,412','INVENTORY_HEALTH'=>'99.2%'] as $k=>$v): ?>
        <span class="ticker-item"><?=$k?><span><?=$v?></span></span>
      <?php endforeach; endfor; ?>
    </div>
  </div>
  <button class="btn btn-ghost btn-sm" onclick="openLoginModal('login')">Sign In</button>
  <button class="btn btn-primary btn-sm" onclick="openLoginModal('register')">Register Free</button>
</nav>

<div class="hero">
  <div class="hero-tag">SA'S PREMIER DETAILING MARKETPLACE</div>
  <h1>DETAIL<span>_</span>HUB<br>LEDGER</h1>
  <p>Buy and sell professional car detailing supplies, equipment, and chemicals. Peer-to-peer, escrow-protected, zero-day settlement.</p>
  <div class="hero-cta">
    <button class="btn btn-primary btn-lg" onclick="document.getElementById('browse-anchor').scrollIntoView({behavior:'smooth'})">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
      Browse Inventory
    </button>
    <button class="btn btn-secondary btn-lg" onclick="openLoginModal('register')">
      Start Selling →
    </button>
  </div>
</div>

<div class="stats-bar">
  <div class="stat-item"><div class="num">2,412</div><div class="lbl">Active Operators</div></div>
  <div class="stat-item"><div class="num">99.2%</div><div class="lbl">Inventory Health</div></div>
  <div class="stat-item"><div class="num">R 4.2M</div><div class="lbl">Transacted</div></div>
  <div class="stat-item"><div class="num">100%</div><div class="lbl">Escrow Protected</div></div>
</div>

<div class="browse-section" id="browse-anchor">
  <div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:32px; flex-wrap:wrap; gap:16px;">
    <div>
      <div style="font-family:var(--font-display);font-size:40px;letter-spacing:0.04em;color:var(--text);">BROWSE INVENTORY</div>
      <p style="font-size:16px;color:var(--text2);margin-top:6px;">Browse freely. Sign in only when you're ready to buy or sell.</p>
    </div>
    <div style="display:flex;gap:12px;">
      <button class="btn btn-primary" onclick="openLoginModal('register')">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        List a Product
      </button>
    </div>
  </div>

  <div class="pub-filter-row">
    <input type="text" class="form-control" id="pub-search"
           placeholder="Search listings…"
           style="flex:1; min-width:200px;" oninput="pubFilter()">
    <select class="form-control" id="pub-cat" style="width:220px;" onchange="pubFilter()">
      <option value="">All Categories</option>
      <?php foreach($categories as $cat): ?>
        <option value="<?=$cat?>"><?=str_replace('_',' ',$cat)?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="product-grid" id="pub-grid">
    <?php if(empty($listings)): ?>
      <p style="grid-column:1/-1;text-align:center;padding:80px 0;color:var(--text3);font-size:18px;">
        No listings yet. <button class="btn btn-primary btn-sm" onclick="openLoginModal('register')" style="margin-left:12px;">Be the first to sell →</button>
      </p>
    <?php else: ?>
    <?php foreach($listings as $l): ?>
    <div class="product-card"
         data-title="<?=strtolower(htmlspecialchars($l['title']))?>"
         data-cat="<?=$l['category']?>"
         onclick="window.location='product.php?id=<?= (int)$l['id'] ?>'">
      <div class="product-img">
        <?= listingImageHtml(listingImageFromRow($l), $l['title']) ?>
        <span class="badge <?=$l['stock_qty']>5?'badge-green':($l['stock_qty']>0?'badge-amber':'badge-red')?>"
              style="position:absolute;top:12px;right:12px;">
          <?=$l['stock_qty']>5?'IN STOCK':($l['stock_qty']>0?'LOW STOCK':'SOLD OUT')?>
        </span>
      </div>
      <div class="product-body">
        <div class="product-name"><?=htmlspecialchars($l['title'])?></div>
        <div class="product-meta"><?=str_replace('_',' ',$l['category'])?> · by <?=htmlspecialchars($l['seller_name'])?></div>
        <p class="body-sm" style="margin-bottom:14px;min-height:42px;">
          <?=htmlspecialchars(substr($l['description'],0,90))?>…
        </p>
        <div class="product-footer">
          <div class="product-price">R <?=number_format($l['price'],2)?></div>
          <div style="display:flex;gap:8px;">
            <a href="product.php?id=<?= (int)$l['id'] ?>" class="btn btn-ghost btn-sm" onclick="event.stopPropagation()">Details</a>
            <?php if($l['stock_qty'] > 0): ?>
            <button class="btn btn-primary btn-sm"
              onclick="event.stopPropagation(); guestBuyNow(<?= (int)$l['id'] ?>, <?= htmlspecialchars(json_encode($l['title']), ENT_QUOTES, 'UTF-8') ?>, <?= (float)$l['price'] ?>, <?= (int)$l['user_id'] ?>)">
              Buy Now
            </button>
            <?php else: ?>
            <span class="badge badge-gray">SOLD OUT</span>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<footer style="background:var(--bg2);border-top:1px solid var(--border);padding:32px 48px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:16px;">
  <div style="font-family:var(--font-display);font-size:20px;letter-spacing:0.08em;color:var(--text);">DETAIL<span style="color:var(--blue-vivid);">_</span>HUB</div>
  <div style="font-family:var(--font-mono);font-size:11px;color:var(--text3);">© 2025 DetailHub · Escrow-protected peer-to-peer marketplace · South Africa</div>
  <div style="display:flex;gap:12px;">
    <button class="btn btn-ghost btn-sm" onclick="openLoginModal('login')">Sign In</button>
    <button class="btn btn-primary btn-sm" onclick="openLoginModal('register')">Register</button>
  </div>
</footer>

<div class="modal-overlay" id="modal-login"
     style="display:<?= ($promptLogin || $loginError || $regError) ? 'flex' : 'none' ?>;">
  <div class="login-modal-box">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:24px;">
      <div>
        <div id="login-modal-heading" style="font-family:var(--font-display);font-size:28px;letter-spacing:0.04em;color:var(--text);">
          Sign in to continue
        </div>
        <p id="login-modal-sub" style="font-size:14px;color:var(--text2);margin-top:6px;">
          Create a free account or sign in to buy, sell, and manage your listings.
        </p>
      </div>
      <button class="modal-close" onclick="document.getElementById('modal-login').style.display='none'">&#x2715;</button>
    </div>

    <?php if($loginError): ?>
      <div class="alert alert-error"><?=htmlspecialchars($loginError)?></div>
    <?php endif; ?>
    <?php if($regError): ?>
      <div class="alert alert-error"><?=htmlspecialchars($regError)?></div>
    <?php endif; ?>
    <?php if($regSuccess): ?>
      <div class="alert alert-success"><?=htmlspecialchars($regSuccess)?></div>
    <?php endif; ?>

    <div class="login-tabs">
      <button class="login-tab active" id="tab-btn-login" onclick="switchLoginPanel('login')">Sign In</button>
      <button class="login-tab"       id="tab-btn-register" onclick="switchLoginPanel('register')">Register Free</button>
    </div>

    <input type="hidden" id="login-next" value="<?=$nextUrl?>">

    <div id="panel-login" class="login-form-panel">
      <form method="POST" action="includes/login_handler.php">
        <?php if($nextUrl): ?>
          <input type="hidden" name="next" value="<?=$nextUrl?>">
        <?php endif; ?>
        <div class="form-group">
          <label class="form-label">Username</label>
          <input type="text" name="username" class="form-control" placeholder="Enter your username" required autofocus>
        </div>
        <div class="form-group">
          <label class="form-label">Password</label>
          <input type="password" name="password" class="form-control" placeholder="Enter your password" required>
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-full" style="margin-top:8px;">
          Sign In &amp; Continue
        </button>
      </form>
      <p style="text-align:center;margin-top:16px;font-size:14px;color:var(--text3);">
        No account? <a href="#" onclick="switchLoginPanel('register');return false;" style="color:var(--blue-sky);">Register free →</a>
      </p>
    </div>

    <div id="panel-register" class="login-form-panel" style="display:none;">
      <form method="POST" action="includes/register_handler.php">
        <div class="form-group">
          <label class="form-label">Username</label>
          <input type="text" name="username" class="form-control" placeholder="Choose a username" required>
        </div>
        <div class="form-group">
          <label class="form-label">Email Address</label>
          <input type="email" name="email" class="form-control" placeholder="your@email.co.za" required>
        </div>
        <div class="form-row">
          <div class="form-group mb-0">
            <label class="form-label">Password</label>
            <input type="password" name="password" class="form-control" placeholder="Min 4 characters" required>
          </div>
          <div class="form-group mb-0">
            <label class="form-label">Confirm</label>
            <input type="password" name="confirm" class="form-control" placeholder="Repeat password" required>
          </div>
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-full" style="margin-top:24px;">
          Create Account &amp; Continue
        </button>
      </form>
      <p style="text-align:center;margin-top:16px;font-size:14px;color:var(--text3);">
        Already have an account? <a href="#" onclick="switchLoginPanel('login');return false;" style="color:var(--blue-sky);">Sign in →</a>
      </p>
    </div>
  </div>
</div>

<script>
function openLoginModal(tab) {
  switchLoginPanel(tab || 'login');
  document.getElementById('modal-login').style.display = 'flex';
}

function switchLoginPanel(tab) {
  ['login','register'].forEach(function(t) {
    var btn   = document.getElementById('tab-btn-' + t);
    var panel = document.getElementById('panel-' + t);
    if (btn)   btn.classList.toggle('active', t === tab);
    if (panel) panel.style.display = t === tab ? 'block' : 'none';
  });
  var heading = document.getElementById('login-modal-heading');
  var sub     = document.getElementById('login-modal-sub');
  if (tab === 'register') {
    if (heading) heading.textContent = 'Create a free account';
    if (sub)     sub.textContent     = 'Join thousands of detailing operators on the ledger.';
  } else {
    if (heading) heading.textContent = 'Sign in to continue';
    if (sub)     sub.textContent     = 'Create a free account or sign in to buy, sell, and manage your listings.';
  }
}

function guestBuyNow(listingId, title, price, sellerId) {
  try {
    sessionStorage.setItem('pendingBuy', JSON.stringify({
      listingId: listingId,
      title:     title,
      price:     price,
      sellerId:  sellerId
    }));
  } catch(e) {}

  var heading = document.getElementById('login-modal-heading');
  var sub     = document.getElementById('login-modal-sub');
  if (heading) heading.textContent = 'Sign in to purchase';
  if (sub)     sub.textContent     = 'You need a free account to buy "' + title + '". It only takes 30 seconds.';

  switchLoginPanel('login');
  document.getElementById('modal-login').style.display = 'flex';
}

function pubFilter() {
  var q   = (document.getElementById('pub-search') || {value:''}).value.toLowerCase().trim();
  var cat = (document.getElementById('pub-cat')    || {value:''}).value;
  document.querySelectorAll('#pub-grid .product-card').forEach(function(card) {
    var t = (card.dataset.title || '').toLowerCase();
    var c = card.dataset.cat || '';
    card.style.display = ((!q || t.includes(q)) && (!cat || c === cat)) ? '' : 'none';
  });
}

var showRegister = <?= json_encode((bool)$regError) ?>;
var showLogin    = <?= json_encode((bool)($promptLogin || $loginError)) ?>;

if (showRegister) {
  switchLoginPanel('register');
} else if (showLogin) {
  switchLoginPanel('login');
}
</script>

<script src="js/app.js"></script>
</body>
</html>