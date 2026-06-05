<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/cart_handler.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.php'); exit;
}

$username = trim($_POST['username'] ?? '');
$password = trim($_POST['password'] ?? '');

if (empty($username) || empty($password)) {
    $_SESSION['login_error'] = 'Please enter your username and password.';
    header('Location: ../index.php?prompt=login'); exit;
}

$db   = getDB();
$stmt = $db->prepare("SELECT id, username, password, role FROM users WHERE username = ? LIMIT 1");
$stmt->execute([$username]);
$user = $stmt->fetch();

if ($user && password_verify($password, $user['password'])) {
    session_regenerate_id(true);
    $_SESSION['user_id']  = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role']     = $user['role'];

    $defaultHome = ($user['role'] === 'admin')
        ? '../admin/admdashboard.php'
        : '../dashboard.php';
    $redirect = $_SESSION['redirect_after_login'] ?? $defaultHome;
    unset($_SESSION['redirect_after_login']);

    // Admins always land in admin panel unless redirect is explicitly admin-safe
    if ($user['role'] === 'admin' && strpos($redirect, 'admdashboard') === false) {
        $redirect = '../admin/admdashboard.php';
    }
    // Regular users cannot use admin URLs after login
    if ($user['role'] !== 'admin' && strpos($redirect, '/admin/') !== false) {
        $redirect = '../dashboard.php';
    }

    // Complete add-to-cart / buy-now started while logged out
    if ($user['role'] !== 'admin') {
        $cartRedirect = applyPendingCartAfterLogin(getDB());
        if ($cartRedirect) {
            $redirect = $cartRedirect;
        }
    } else {
        unset($_SESSION['pending_cart']);
    }

    header('Location: ' . $redirect);
} else {
    $_SESSION['login_error'] = 'Invalid username or password.';
    // Preserve the intended destination
    $dest = $_SESSION['redirect_after_login'] ?? '';
    header('Location: ../index.php?prompt=login' . ($dest ? '&next=' . urlencode($dest) : ''));
}
exit;
?>