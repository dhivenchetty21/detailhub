<?php
// Hide PHP notices/warnings from leaking into HTML
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);
require_once '../includes/auth.php';
require_once '../includes/db.php';
require_once '../includes/helpers.php';

if (!isLoggedIn()) {
    header('Location: ../index.php?prompt=login'); exit;
}
if (!isAdmin()) {
    header('Location: ../index.php?prompt=login');
    exit;
}

$user = currentUser();
$db   = getDB();

$msgSuccess = '';
$msgError   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['admin_action'])) {
    $action = $_POST['admin_action'];

    // ---- Update user role + status ----
    if ($action === 'update_user') {
        $uid    = (int)$_POST['user_id'];
        $role   = in_array($_POST['role'],   ['admin','user'])                      ? $_POST['role']   : 'user';
        $status = in_array($_POST['status'], ['active','suspended','banned'])        ? $_POST['status'] : 'active';

        if ($uid === (int)$user['id']) {
            $msgError = 'Security: You cannot modify your own role or status.';
        } else {
            try {
                $stmt = $db->prepare("UPDATE users SET role = ?, `status` = ? WHERE id = ?");
                $stmt->execute([$role, $status, $uid]);
                $msgSuccess = 'User updated successfully.';
            } catch (PDOException $e) {
                $msgError = 'Database error updating user: ' . $e->getMessage();
            }
        }
    }

    // ---- Delete user (safe cascade delete) ----
    if ($action === 'delete_user') {
        $uid = (int)$_POST['user_id'];

        if ($uid === (int)$user['id']) {
            $msgError = 'Security: You cannot delete your own account.';
        } else {
            try {
                // Disable FK checks so we can delete regardless of constraints
                $db->exec("SET FOREIGN_KEY_CHECKS = 0");

                // Delete in dependency order
                $db->prepare("DELETE FROM messages     WHERE sender_id = ? OR recipient_id = ?")->execute([$uid, $uid]);
                $db->prepare("DELETE FROM transactions WHERE buyer_id  = ? OR seller_id    = ?")->execute([$uid, $uid]);
                $db->prepare("DELETE FROM listings     WHERE user_id   = ?")->execute([$uid]);
                $db->prepare("DELETE FROM users        WHERE id        = ?")->execute([$uid]);

                $db->exec("SET FOREIGN_KEY_CHECKS = 1");

                $msgSuccess = 'User account and all linked data permanently removed.';
            } catch (PDOException $e) {
                $db->exec("SET FOREIGN_KEY_CHECKS = 1"); // always re-enable
                $msgError = 'Database error deleting user: ' . $e->getMessage();
            }
        }
    }

    // ---- Take down / restore listing ----
    if ($action === 'takedown_listing') {
        $lid   = (int)$_POST['listing_id'];
        $newSt = $_POST['new_status'] ?? 'draft';
        $newSt = in_array($newSt, ['live','draft','sold_out']) ? $newSt : 'draft';
        try {
            $db->prepare("UPDATE listings SET status = ? WHERE id = ?")->execute([$newSt, $lid]);
            $msgSuccess = 'Listing status updated to ' . strtoupper($newSt) . '.';
        } catch (PDOException $e) {
            $msgError = 'Database error: ' . $e->getMessage();
        }
    }

    // ---- Edit listing details (admin) ----
    if ($action === 'edit_listing') {
        $lid   = (int)$_POST['listing_id'];
        $title = trim($_POST['title']       ?? '');
        $cat   = trim($_POST['category']    ?? '');
        $desc  = trim($_POST['description'] ?? '');
        $price = floatval($_POST['price']   ?? 0);
        $qty   = max(0, intval($_POST['stock_qty'] ?? 0));
        $st    = in_array($_POST['status'], ['live','draft','sold_out']) ? $_POST['status'] : 'draft';

        if (empty($title) || $price <= 0) {
            $msgError = 'Title and a valid price are required.';
        } else {
            try {
                $imageUrl = handleImageUpload();
                if ($imageUrl !== '') {
                    $stmt = $db->prepare(
                        'UPDATE listings SET title=?, category=?, description=?, price=?, stock_qty=?, status=?, image_url=? WHERE id=?'
                    );
                    $stmt->execute([$title, $cat, $desc, $price, $qty, $st, $imageUrl, $lid]);
                } else {
                    $stmt = $db->prepare(
                        'UPDATE listings SET title=?, category=?, description=?, price=?, stock_qty=?, status=? WHERE id=?'
                    );
                    $stmt->execute([$title, $cat, $desc, $price, $qty, $st, $lid]);
                }
                $msgSuccess = 'Listing updated successfully.';
            } catch (PDOException $e) {
                $msgError = 'Database error: ' . $e->getMessage();
            }
        }
    }

    // ---- Update transaction status ----
    if ($action === 'update_tx') {
        $txId    = (int)$_POST['tx_id'];
        $newSt   = $_POST['tx_status'] ?? '';
        $allowed = ['pending','escrow','dispatched','complete','cancelled'];
        if (in_array($newSt, $allowed)) {
            try {
                $db->prepare("UPDATE transactions SET status = ? WHERE id = ?")->execute([$newSt, $txId]);
                $msgSuccess = 'Transaction updated to ' . strtoupper($newSt) . '.';
            } catch (PDOException $e) {
                $msgError = 'Database error: ' . $e->getMessage();
            }
        } else {
            $msgError = 'Invalid transaction status value.';
        }
    }
}

// Load dashboard stats and tables; tolerate missing users.status column
try {
    $totalUsers        = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $totalListings     = $db->query("SELECT COUNT(*) FROM listings")->fetchColumn();
    $totalTransactions = $db->query("SELECT COUNT(*) FROM transactions")->fetchColumn();
    $globalVolume      = $db->query("SELECT COALESCE(SUM(total_due),0) FROM transactions WHERE status='complete'")->fetchColumn();
    $pendingEscrow     = $db->query("SELECT COALESCE(SUM(total_due),0) FROM transactions WHERE status='escrow'")->fetchColumn();
    $totalLive         = $db->query("SELECT COUNT(*) FROM listings WHERE status='live'")->fetchColumn();
    $totalAdmins       = $db->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();

    // Check if status column exists before querying it
    $hasStatusCol = false;
    try {
        $db->query("SELECT `status` FROM users LIMIT 1");
        $hasStatusCol = true;
    } catch (PDOException $e) {
        $hasStatusCol = false;
    }

    $totalRestricted = $hasStatusCol
        ? $db->query("SELECT COUNT(*) FROM users WHERE `status` IN ('suspended','banned')")->fetchColumn()
        : 0;

    // Users query — include status only if column exists
    if ($hasStatusCol) {
        $allUsers = $db->query("
            SELECT u.id, u.username, u.email, u.role, u.`status`, u.created_at,
                   COUNT(DISTINCT l.id) AS listing_count,
                   COUNT(DISTINCT t.id) AS order_count
            FROM users u
            LEFT JOIN listings l ON l.user_id = u.id
            LEFT JOIN transactions t ON t.buyer_id = u.id
            GROUP BY u.id
            ORDER BY u.created_at DESC
        ")->fetchAll();
    } else {
        $allUsers = $db->query("
            SELECT u.id, u.username, u.email, u.role,
                   'active' AS `status`, u.created_at,
                   COUNT(DISTINCT l.id) AS listing_count,
                   COUNT(DISTINCT t.id) AS order_count
            FROM users u
            LEFT JOIN listings l ON l.user_id = u.id
            LEFT JOIN transactions t ON t.buyer_id = u.id
            GROUP BY u.id
            ORDER BY u.created_at DESC
        ")->fetchAll();

        $msgError = '⚠ The "status" column is missing from the users table. Run fix_database.sql in phpMyAdmin, then reload this page.';
    }

    $allListings = $db->query("
        SELECT l.id, l.title, l.category, l.price, l.status, l.description, l.image_url,
               l.stock_qty, l.created_at, u.username AS seller_name
        FROM listings l
        JOIN users u ON l.user_id = u.id
        ORDER BY l.created_at DESC
    ")->fetchAll();

    $allTransactions = $db->query("
        SELECT t.*, l.title AS listing_title,
               b.username AS buyer_name, s.username AS seller_name
        FROM transactions t
        JOIN listings l ON t.listing_id = l.id
        JOIN users b ON t.buyer_id  = b.id
        JOIN users s ON t.seller_id = s.id
        ORDER BY t.created_at DESC
    ")->fetchAll();

    $recentTransactions = array_slice($allTransactions, 0, 8);

} catch (PDOException $e) {
    die('<div style="font-family:monospace;padding:40px;color:#e04040;background:#0b0e18;min-height:100vh;">
        <h2>Database error on admin/dashboard.php</h2>
        <p style="color:#99a8cc;margin-top:12px;">' . htmlspecialchars($e->getMessage()) . '</p>
        <p style="margin-top:20px;color:#4a5a80;">Most likely fix: run <strong>fix_database.sql</strong> in phpMyAdmin then reload.</p>
    </div>');
}

$categories = [
    'WAX_AND_SEALANTS','POLISHERS','MICROFIBER',
    'CERAMIC_COATINGS','WASH_EQUIPMENT','LOGISTICS_EQUIPMENT',
];
$statusBadge = [
    'pending'    => 'badge-gray',
    'escrow'     => 'badge-bright',
    'dispatched' => 'badge-blue',
    'complete'   => 'badge-green',
    'cancelled'  => 'badge-red',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>DetailHub — Admin Panel</title>
  <link rel="stylesheet" href="../css/style.css">
  <style>
    body { background: var(--bg); }
    .adm-wrap { display:flex; flex-direction:column; min-height:100vh; }

    .adm-topbar {
      background: var(--bg2);
      border-bottom: 2px solid var(--blue-mid);
      padding: 0 48px; height: 64px;
      display:flex; align-items:center; justify-content:space-between;
      position:sticky; top:0; z-index:200;
    }
    .adm-logo {
      font-family:var(--font-display); font-size:22px;
      letter-spacing:0.1em; color:var(--text);
      display:flex; align-items:center; gap:10px;
    }
    .adm-logo span  { color:var(--blue-vivid); }
    .mgmt-tag {
      font-family:var(--font-mono); font-size:11px;
      color:var(--blue-sky); letter-spacing:0.14em;
      background:var(--blue-dim); border:1px solid var(--blue-border);
      padding:3px 8px; border-radius:4px;
    }

    .adm-layout  { display:flex; flex:1; }
    .adm-sidebar {
      width:220px; flex-shrink:0;
      background:var(--bg2); border-right:1px solid var(--border);
      padding:24px 0;
      position:sticky; top:64px; height:calc(100vh - 64px); overflow-y:auto;
    }
    .adm-nav { list-style:none; padding:0 12px; }
    .adm-nav li+li { margin-top:2px; }
    .adm-nav a {
      display:flex; align-items:center; gap:10px;
      width:100%; padding:10px 14px;
      border:none; background:none; cursor:pointer;
      color:var(--text2); font-size:14px;
      border-radius:var(--radius); text-decoration:none;
      transition:background 0.12s, color 0.12s;
    }
    .adm-nav a:hover { background:var(--surface2); color:var(--text); }
    .adm-nav a.active {
      background:var(--blue-dim); color:var(--blue-sky);
      border-left:2px solid var(--blue-vivid);
    }
    .adm-nav svg { width:17px; height:17px; flex-shrink:0; }
    .adm-lbl {
      font-family:var(--font-mono); font-size:10px; letter-spacing:0.16em;
      text-transform:uppercase; color:var(--text4); padding:16px 20px 6px;
    }

    .adm-content  { flex:1; padding:40px 48px; overflow-x:hidden; }
    .adm-panel    { display:none; }
    .adm-panel.active { display:block; animation:panelIn 0.18s ease; }
    @keyframes panelIn { from{opacity:0;transform:translateY(5px)} to{opacity:1;transform:translateY(0)} }
    .panel-hdr { margin-bottom:28px; }
    .panel-hdr p { font-size:15px; color:var(--text2); margin-top:6px; }

    .inline-form { display:inline-block; margin:0; }

    .sel {
      padding:5px 10px; font-size:13px;
      background:var(--surface2); color:var(--text);
      border:1px solid var(--border2); border-radius:var(--radius);
      cursor:pointer; font-family:var(--font-mono);
    }
    .sel:focus { outline:none; border-color:var(--blue-vivid); }

    .u-av {
      width:34px; height:34px; border-radius:50%;
      background:linear-gradient(135deg,var(--blue-mid),var(--blue-vivid));
      display:flex; align-items:center; justify-content:center;
      font-family:var(--font-display); font-size:15px; color:#fff; flex-shrink:0;
    }

    .adm-stats { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:28px; }
    .adm-stats2{ display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:40px; }

    .sdot { display:inline-block; width:8px; height:8px; border-radius:50%; margin-right:5px; }
    .sdot-active    { background:#22c55e; }
    .sdot-suspended { background:#f59e0b; }
    .sdot-banned    { background:#e04040; }

    /* Warning banner */
    .warn-banner {
      background: rgba(245,158,11,0.12); border:1px solid rgba(245,158,11,0.3);
      color:#f59e0b; padding:14px 18px; border-radius:6px;
      font-family:var(--font-mono); font-size:13px; margin-bottom:24px;
      line-height:1.6;
    }
  </style>
</head>
<body>
<div class="adm-wrap">

<div class="ticker-bar">
  <div class="ticker-track">
    <?php for($i=0;$i<3;$i++): ?>
      <span class="ticker-item">ADMIN_WORKSPACE<span>ACTIVE</span></span>
      <span class="ticker-item">CORE_LEDGER_ACCESS<span>GRANTED</span></span>
      <span class="ticker-item">TOTAL_USERS<span><?= $totalUsers ?></span></span>
      <span class="ticker-item">PLATFORM_VOLUME<span>R <?= number_format($globalVolume,0) ?></span></span>
    <?php endfor; ?>
  </div>
</div>

<header class="adm-topbar">
  <div class="adm-logo">
    DETAIL<span>_</span>HUB <span class="mgmt-tag">ADMIN</span>
  </div>
  <div style="display:flex;align-items:center;gap:14px;">
    <span class="label">
      Signed in as <strong style="color:var(--blue-sky);"><?= htmlspecialchars($user['username']) ?></strong>
    </span>
    <a href="../index.php" class="btn btn-ghost btn-sm">View Storefront</a>
    <a href="../includes/logout.php" class="btn btn-danger btn-sm">Sign Out</a>
  </div>
</header>

<div class="adm-layout">

<aside class="adm-sidebar">
  <div class="adm-lbl">Overview</div>
  <ul class="adm-nav">
    <li><a href="#" class="active" onclick="showPanel('overview');return false;">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
      Dashboard
    </a></li>
  </ul>
  <div class="adm-lbl">Management</div>
  <ul class="adm-nav">
    <li><a href="#" onclick="showPanel('users');return false;">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      Users &amp; Roles
      <span class="nav-badge" style="margin-left:auto;"><?= $totalUsers ?></span>
    </a></li>
    <li><a href="#" onclick="showPanel('listings');return false;">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
      Listings
      <span class="nav-badge" style="margin-left:auto;"><?= $totalListings ?></span>
    </a></li>
    <li><a href="#" onclick="showPanel('transactions');return false;">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
      Transactions
      <span class="nav-badge" style="margin-left:auto;"><?= $totalTransactions ?></span>
    </a></li>
  </ul>
</aside>

<main class="adm-content">

  <?php if (!$hasStatusCol): ?>
  <div class="warn-banner">
    ⚠ ACTION REQUIRED — The <code>status</code> column is missing from the <code>users</code> table.<br>
    Open phpMyAdmin → select <strong>detailhub</strong> → click the <strong>SQL</strong> tab →
    paste and run <strong>fix_database.sql</strong> → then reload this page.<br>
    Suspend/Ban/Delete will not work until this is done.
  </div>
  <?php endif; ?>

  <?php if ($msgSuccess): ?>
    <div class="alert alert-success" style="margin-bottom:20px;"><?= htmlspecialchars($msgSuccess) ?></div>
  <?php endif; ?>
  <?php if ($msgError && $hasStatusCol): ?>
    <div class="alert alert-error" style="margin-bottom:20px;"><?= htmlspecialchars($msgError) ?></div>
  <?php endif; ?>

  <div id="panel-overview" class="adm-panel active">
    <div class="panel-hdr">
      <div class="display-md">Platform Overview</div>
      <p>Live marketplace metrics and system health.</p>
    </div>

    <div class="adm-stats">
      <div class="stat-card">
        <div class="label">Registered Users</div>
        <div class="stat-num"><?= $totalUsers ?></div>
      </div>
      <div class="stat-card">
        <div class="label">Total Listings</div>
        <div class="stat-num"><?= $totalListings ?></div>
      </div>
      <div class="stat-card">
        <div class="label">Live Listings</div>
        <div class="stat-num"><?= $totalLive ?></div>
      </div>
      <div class="stat-card highlight">
        <div class="label">Settled Volume</div>
        <div class="stat-num">R <?= number_format($globalVolume,0) ?></div>
      </div>
    </div>
    <div class="adm-stats2">
      <div class="stat-card" style="background:rgba(245,158,11,0.08);border-color:rgba(245,158,11,0.25);">
        <div class="label">Pending Escrow</div>
        <div class="stat-num" style="font-size:30px;color:#f59e0b;">R <?= number_format($pendingEscrow,0) ?></div>
      </div>
      <div class="stat-card">
        <div class="label">Total Orders</div>
        <div class="stat-num" style="font-size:30px;"><?= $totalTransactions ?></div>
      </div>
      <div class="stat-card">
        <div class="label">Active Admins</div>
        <div class="stat-num" style="font-size:30px;"><?= $totalAdmins ?></div>
      </div>
      <div class="stat-card" style="background:var(--red-dim);border-color:rgba(224,64,64,0.25);">
        <div class="label">Suspended / Banned</div>
        <div class="stat-num" style="font-size:30px;color:var(--red);"><?= $totalRestricted ?></div>
      </div>
    </div>

    <div class="card card-pad">
      <div class="flex-between mb-20">
        <div class="heading-md">Recent Transactions</div>
        <button class="btn btn-ghost btn-sm" onclick="showPanel('transactions')">View All →</button>
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>TX</th><th>Product</th><th>Buyer</th><th>Seller</th><th>Total</th><th>Status</th><th>Date</th></tr>
          </thead>
          <tbody>
            <?php foreach ($recentTransactions as $t): ?>
            <tr>
              <td><code style="font-size:12px;">#<?= $t['id'] ?></code></td>
              <td><strong><?= htmlspecialchars(substr($t['listing_title'],0,30)) ?></strong></td>
              <td><?= htmlspecialchars($t['buyer_name']) ?></td>
              <td><?= htmlspecialchars($t['seller_name']) ?></td>
              <td><strong>R <?= number_format($t['total_due'],2) ?></strong></td>
              <td><span class="badge <?= $statusBadge[$t['status']] ?? 'badge-gray' ?>"><?= strtoupper($t['status']) ?></span></td>
              <td><?= date('d M Y', strtotime($t['created_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($recentTransactions)): ?>
              <tr><td colspan="7" style="text-align:center;padding:24px;color:var(--text3);">No transactions yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div id="panel-users" class="adm-panel">
    <div class="panel-hdr">
      <div class="display-md">Users &amp; Roles</div>
      <p>Manage operator accounts, access levels, and account status.</p>
    </div>

    <div style="display:flex;gap:12px;margin-bottom:20px;flex-wrap:wrap;">
      <input type="text" class="form-control" id="user-search"
             placeholder="Search username or email…"
             style="flex:1;min-width:200px;" oninput="filterUsers()">
      <select class="form-control" id="role-filter" style="width:150px;" onchange="filterUsers()">
        <option value="">All Roles</option>
        <option value="admin">Admin</option>
        <option value="user">User</option>
      </select>
      <select class="form-control" id="status-filter" style="width:160px;" onchange="filterUsers()">
        <option value="">All Statuses</option>
        <option value="active">Active</option>
        <option value="suspended">Suspended</option>
        <option value="banned">Banned</option>
      </select>
    </div>

    <div class="card card-pad" style="padding:0;">
      <div class="table-wrap">
        <table id="users-table">
          <thead>
            <tr>
              <th>User</th><th>Email</th><th>Role</th><th>Status</th>
              <th>Listings</th><th>Orders</th><th>Joined</th>
              <th style="min-width:240px;">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($allUsers as $u):
              $uStatus  = $u['status'] ?? 'active';
              $dotClass = $uStatus === 'active' ? 'sdot-active' : ($uStatus === 'suspended' ? 'sdot-suspended' : 'sdot-banned');
            ?>
            <tr data-username="<?= strtolower(htmlspecialchars($u['username'])) ?>"
                data-email="<?= strtolower(htmlspecialchars($u['email'])) ?>"
                data-role="<?= $u['role'] ?>"
                data-status="<?= $uStatus ?>">

              <td>
                <div style="display:flex;align-items:center;gap:10px;">
                  <div class="u-av"><?= strtoupper(substr($u['username'],0,1)) ?></div>
                  <div>
                    <div style="font-weight:600;color:var(--text);"><?= htmlspecialchars($u['username']) ?></div>
                    <div class="label">#<?= $u['id'] ?></div>
                  </div>
                </div>
              </td>

              <td style="color:var(--text2);font-size:14px;"><?= htmlspecialchars($u['email']) ?></td>

              <td>
                <span class="badge <?= $u['role']==='admin' ? 'badge-blue' : 'badge-gray' ?>">
                  <?= strtoupper($u['role']) ?>
                </span>
              </td>

              <td>
                <span class="sdot <?= $dotClass ?>"></span>
                <span style="font-size:14px;color:var(--text2);"><?= ucfirst($uStatus) ?></span>
              </td>

              <td style="text-align:center;"><?= (int)$u['listing_count'] ?></td>
              <td style="text-align:center;"><?= (int)$u['order_count'] ?></td>
              <td style="font-size:13px;color:var(--text2);"><?= date('d M Y', strtotime($u['created_at'])) ?></td>

              <td>
                <?php if ($u['id'] !== (int)$user['id']): ?>
                <form method="POST"
                      style="display:flex;gap:6px;align-items:center;margin-bottom:8px;flex-wrap:wrap;">
                  <input type="hidden" name="admin_action" value="update_user">
                  <input type="hidden" name="user_id"      value="<?= $u['id'] ?>">

                  <select name="role" class="sel">
                    <option value="user"  <?= $u['role']==='user'  ? 'selected':'' ?>>User</option>
                    <option value="admin" <?= $u['role']==='admin' ? 'selected':'' ?>>Admin</option>
                  </select>

                  <select name="status" class="sel">
                    <option value="active"    <?= $uStatus==='active'    ? 'selected':'' ?>>Active</option>
                    <option value="suspended" <?= $uStatus==='suspended' ? 'selected':'' ?>>Suspended</option>
                    <option value="banned"    <?= $uStatus==='banned'    ? 'selected':'' ?>>Banned</option>
                  </select>

                  <button type="submit" class="btn btn-primary btn-sm">Save</button>
                </form>

                <!-- Delete form — separate, requires confirmation -->
                <form method="POST" class="inline-form"
                      onsubmit="return confirm('Permanently delete <?= addslashes(htmlspecialchars($u['username'])) ?> and ALL their listings, orders, and messages?\n\nThis cannot be undone.');">
                  <input type="hidden" name="admin_action" value="delete_user">
                  <input type="hidden" name="user_id"      value="<?= $u['id'] ?>">
                  <button type="submit" class="btn btn-danger btn-sm" style="width:100%;">
                    Delete Account
                  </button>
                </form>

                <?php else: ?>
                  <span class="label" style="color:var(--text3);">Current session</span>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div id="panel-listings" class="adm-panel">
    <div class="panel-hdr">
      <div class="display-md">Listing Moderation</div>
      <p>Edit, suspend, restore, or remove listings from the marketplace.</p>
    </div>

    <div style="display:flex;gap:12px;margin-bottom:20px;flex-wrap:wrap;">
      <input type="text" class="form-control" id="listing-search"
             placeholder="Search title or seller…"
             style="flex:1;min-width:200px;" oninput="filterListings()">
      <select class="form-control" id="lst-status" style="width:150px;" onchange="filterListings()">
        <option value="">All Statuses</option>
        <option value="live">Live</option>
        <option value="draft">Draft</option>
        <option value="sold_out">Sold Out</option>
      </select>
      <select class="form-control" id="lst-cat" style="width:200px;" onchange="filterListings()">
        <option value="">All Categories</option>
        <?php foreach ($categories as $cat): ?>
          <option value="<?= $cat ?>"><?= str_replace('_',' ',$cat) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="card card-pad" style="padding:0;">
      <div class="table-wrap">
        <table id="listings-table">
          <thead>
            <tr>
              <th>ID</th><th>Image</th><th>Product</th><th>Seller</th><th>Category</th>
              <th>Price</th><th>Stock</th><th>Status</th><th>Date</th>
              <th style="min-width:170px;">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($allListings as $l): ?>
            <tr data-title="<?= strtolower(htmlspecialchars($l['title'])) ?>"
                data-seller="<?= strtolower(htmlspecialchars($l['seller_name'])) ?>"
                data-status="<?= $l['status'] ?>"
                data-cat="<?= $l['category'] ?>">
				<td style="vertical-align: middle;"><code style="font-size:12px;">#<?= htmlspecialchars($l['id']) ?></code></td>
    
				<td style="width: 55px; vertical-align: middle;">
					<div style="width: 40px; height: 40px; border-radius: 6px; overflow: hidden; background: #2a2a2a; display: flex; align-items: center; justify-content: center; border: 1px solid #3d3d3d;">
						<?php if (!empty($l['image_url'])): ?>
							<img src="../<?= htmlspecialchars($l['image_url']) ?>" alt="Thumb" style="width: 100%; height: 100%; object-fit: cover;">
						<?php else: ?>
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="width: 18px; height: 18px; color: #666;">
						<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
							</svg>
						<?php endif; ?>
					</div>
				</td>

              <td>
                <strong><?= htmlspecialchars($l['title']) ?></strong><br>
                <span class="label"><?= htmlspecialchars(substr($l['description'],0,40)) ?>…</span>
              </td>
              <td><?= htmlspecialchars($l['seller_name']) ?></td>
              <td style="font-size:13px;"><?= str_replace('_',' ',$l['category']) ?></td>
              <td><strong>R <?= number_format($l['price'],2) ?></strong></td>
              <td><?= $l['stock_qty'] ?></td>
              <td>
                <span class="badge <?= $l['status']==='live'?'badge-green':($l['status']==='draft'?'badge-gray':'badge-red') ?>">
                  <?= strtoupper($l['status']) ?>
                </span>
              </td>
              <td style="font-size:13px;color:var(--text2);"><?= date('d M Y',strtotime($l['created_at'])) ?></td>
              <td>
                <div style="display:flex;flex-direction:column;gap:6px;">
                  <button class="btn btn-ghost btn-sm"
                          onclick="openEditListing(<?= htmlspecialchars(json_encode($l)) ?>)">
                    Edit Details
                  </button>
                  <?php if ($l['status'] === 'live'): ?>
                    <form method="POST" class="inline-form"
                          onsubmit="return confirm('Take down this listing from public view?');">
                      <input type="hidden" name="admin_action" value="takedown_listing">
                      <input type="hidden" name="listing_id"   value="<?= $l['id'] ?>">
                      <input type="hidden" name="new_status"   value="draft">
                      <button type="submit" class="btn btn-danger btn-sm" style="width:100%;">Take Down</button>
                    </form>
                  <?php else: ?>
                    <form method="POST" class="inline-form">
                      <input type="hidden" name="admin_action" value="takedown_listing">
                      <input type="hidden" name="listing_id"   value="<?= $l['id'] ?>">
                      <input type="hidden" name="new_status"   value="live">
                      <button type="submit" class="btn btn-primary btn-sm" style="width:100%;">Restore Live</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($allListings)): ?>
              <tr><td colspan="9" style="text-align:center;padding:24px;color:var(--text3);">No listings in the system.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div id="panel-transactions" class="adm-panel">
    <div class="panel-hdr">
      <div class="display-md">Transaction Ledger</div>
      <p>All platform escrow channels and order history.</p>
    </div>

    <div style="display:flex;gap:12px;margin-bottom:20px;flex-wrap:wrap;">
      <input type="text" class="form-control" id="tx-search"
             placeholder="Search product, buyer, or seller…"
             style="flex:1;min-width:200px;" oninput="filterTransactions()">
      <select class="form-control" id="tx-status" style="width:180px;" onchange="filterTransactions()">
        <option value="">All Statuses</option>
        <option value="pending">Pending</option>
        <option value="escrow">Escrow</option>
        <option value="dispatched">Dispatched</option>
        <option value="complete">Complete</option>
        <option value="cancelled">Cancelled</option>
      </select>
    </div>

    <div class="card card-pad" style="padding:0;">
      <div class="table-wrap">
        <table id="tx-table">
          <thead>
            <tr>
              <th>TX</th><th>Product</th><th>Buyer</th><th>Seller</th>
              <th>Total</th><th>Payment</th><th>Status</th><th>Date</th>
              <th style="min-width:190px;">Update Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($allTransactions as $t): ?>
            <tr data-product="<?= strtolower(htmlspecialchars($t['listing_title'])) ?>"
                data-buyer="<?= strtolower(htmlspecialchars($t['buyer_name'])) ?>"
                data-seller="<?= strtolower(htmlspecialchars($t['seller_name'])) ?>"
                data-status="<?= $t['status'] ?>">
              <td><code style="font-size:12px;">#<?= $t['id'] ?></code></td>
              <td><strong><?= htmlspecialchars(substr($t['listing_title'],0,26)) ?></strong></td>
              <td><?= htmlspecialchars($t['buyer_name']) ?></td>
              <td><?= htmlspecialchars($t['seller_name']) ?></td>
              <td><strong>R <?= number_format($t['total_due'],2) ?></strong></td>
              <td style="font-size:13px;"><?= htmlspecialchars($t['payment_method'] ?: '—') ?></td>
              <td>
                <span class="badge <?= $statusBadge[$t['status']] ?? 'badge-gray' ?>">
                  <?= strtoupper($t['status']) ?>
                </span>
              </td>
              <td style="font-size:13px;color:var(--text2);"><?= date('d M Y', strtotime($t['created_at'])) ?></td>
              <td>
                <form method="POST" style="display:flex;gap:6px;align-items:center;">
                  <input type="hidden" name="admin_action" value="update_tx">
                  <input type="hidden" name="tx_id"        value="<?= $t['id'] ?>">
                  <select name="tx_status" class="sel" style="flex:1;">
                    <?php foreach (['pending','escrow','dispatched','complete','cancelled'] as $s): ?>
                      <option value="<?= $s ?>" <?= $t['status']===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button type="submit" class="btn btn-primary btn-sm">Set</button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($allTransactions)): ?>
              <tr><td colspan="9" style="text-align:center;padding:24px;color:var(--text3);">No transactions yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

</main>
</div>
</div>

<div class="modal-overlay" id="modal-edit-listing" style="display:none;">
  <div class="modal" style="max-width:640px;">
    <div class="modal-header">
      <div class="display-sm">Edit Listing</div>
      <button class="modal-close"
              onclick="document.getElementById('modal-edit-listing').style.display='none'">&#x2715;</button>
    </div>
    <form method="POST" enctype="multipart/form-data">
      <input type="hidden" name="admin_action" value="edit_listing">
      <input type="hidden" name="listing_id"   id="el-id" value="">

      <div class="form-group">
        <label class="form-label">Product Title</label>
        <input type="text" name="title" id="el-title" class="form-control" required>
      </div>

      <div class="form-group">
        <label class="form-label">Product Image</label>
        <div id="el-image-preview" style="margin-bottom:10px;display:none;">
          <img id="el-image-img" src="" alt="Current" style="max-height:120px;border-radius:8px;border:1px solid var(--border);">
        </div>
        <input type="file" name="product_image" class="form-control" accept="image/*">
        <p class="body-sm" style="color:var(--text3);margin-top:6px;">Leave empty to keep the current image.</p>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
        <div class="form-group">
          <label class="form-label">Category</label>
          <select name="category" id="el-category" class="form-control">
            <?php foreach ($categories as $cat): ?>
              <option value="<?= $cat ?>"><?= str_replace('_',' ',$cat) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Price (ZAR)</label>
          <div class="input-prefix-wrap">
            <span class="input-prefix">R</span>
            <input type="number" name="price" id="el-price" class="form-control"
                   step="0.01" min="0.01" required>
          </div>
        </div>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
        <div class="form-group">
          <label class="form-label">Stock Quantity</label>
          <input type="number" name="stock_qty" id="el-stock" class="form-control" min="0">
        </div>
        <div class="form-group">
          <label class="form-label">Status</label>
          <select name="status" id="el-status" class="form-control">
            <option value="live">Live</option>
            <option value="draft">Draft</option>
            <option value="sold_out">Sold Out</option>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Description</label>
        <textarea name="description" id="el-description" class="form-control" rows="4"></textarea>
      </div>

      <div class="form-group">
        <label class="form-label">Listed By</label>
        <div id="el-seller"
             style="background:var(--surface2);color:var(--text2);padding:13px 16px;border-radius:var(--radius);border:1.5px solid var(--border);font-size:15px;"></div>
      </div>

      <div style="display:flex;gap:12px;margin-top:8px;">
        <button type="button" class="btn btn-ghost"
                onclick="document.getElementById('modal-edit-listing').style.display='none'"
                style="flex:1;">Cancel</button>
        <button type="submit" class="btn btn-primary" style="flex:2;">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script>
/* ---- Panel switcher ---- */
function showPanel(id) {
  document.querySelectorAll('.adm-panel').forEach(function(p) {
    p.classList.remove('active');
  });
  document.querySelectorAll('.adm-nav a').forEach(function(a) {
    a.classList.remove('active');
  });
  var panel = document.getElementById('panel-' + id);
  if (panel) panel.classList.add('active');
  var link = document.querySelector('.adm-nav a[onclick*="' + id + '"]');
  if (link) link.classList.add('active');
}

/* ---- User filter ---- */
function filterUsers() {
  var q      = (document.getElementById('user-search').value   || '').toLowerCase();
  var role   =  document.getElementById('role-filter').value;
  var status =  document.getElementById('status-filter').value;
  document.querySelectorAll('#users-table tbody tr').forEach(function(row) {
    var qOk = !q      || (row.dataset.username||'').includes(q) || (row.dataset.email||'').includes(q);
    var rOk = !role   || row.dataset.role   === role;
    var sOk = !status || row.dataset.status === status;
    row.style.display = (qOk && rOk && sOk) ? '' : 'none';
  });
}

/* ---- Listing filter ---- */
function filterListings() {
  var q      = (document.getElementById('listing-search').value || '').toLowerCase();
  var status =  document.getElementById('lst-status').value;
  var cat    =  document.getElementById('lst-cat').value;
  document.querySelectorAll('#listings-table tbody tr').forEach(function(row) {
    var qOk = !q      || (row.dataset.title||'').includes(q)  || (row.dataset.seller||'').includes(q);
    var sOk = !status || row.dataset.status === status;
    var cOk = !cat    || row.dataset.cat    === cat;
    row.style.display = (qOk && sOk && cOk) ? '' : 'none';
  });
}

/* ---- Transaction filter ---- */
function filterTransactions() {
  var q      = (document.getElementById('tx-search').value || '').toLowerCase();
  var status =  document.getElementById('tx-status').value;
  document.querySelectorAll('#tx-table tbody tr').forEach(function(row) {
    var qOk = !q      || (row.dataset.product||'').includes(q)
                      || (row.dataset.buyer||'').includes(q)
                      || (row.dataset.seller||'').includes(q);
    var sOk = !status || row.dataset.status === status;
    row.style.display = (qOk && sOk) ? '' : 'none';
  });
}

/* ---- Edit listing modal ---- */
function openEditListing(l) {
  document.getElementById('el-id').value           = l.id           || '';
  document.getElementById('el-title').value        = l.title        || '';
  document.getElementById('el-category').value     = l.category     || '';
  document.getElementById('el-price').value        = l.price        || '';
  document.getElementById('el-stock').value        = l.stock_qty    || 0;
  document.getElementById('el-status').value       = l.status       || 'draft';
  document.getElementById('el-description').value  = l.description  || '';
  document.getElementById('el-seller').textContent = l.seller_name  || '—';
  var preview = document.getElementById('el-image-preview');
  var imgEl   = document.getElementById('el-image-img');
  if (l.image_url) {
    imgEl.src = '../' + l.image_url;
    preview.style.display = 'block';
  } else {
    preview.style.display = 'none';
    imgEl.src = '';
  }
  document.getElementById('modal-edit-listing').style.display = 'flex';
}

/* Close modal on overlay click or Escape */
document.addEventListener('click', function(e) {
  if (e.target.id === 'modal-edit-listing') e.target.style.display = 'none';
});
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    var m = document.getElementById('modal-edit-listing');
    if (m) m.style.display = 'none';
  }
});
</script>
</body>
</html>