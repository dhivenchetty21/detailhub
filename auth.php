<?php

if (session_status() === PHP_SESSION_NONE) session_start();

// Require the DB file once internally so we can perform status lookups securely
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

/**
 * Checks if the user is logged in AND is not suspended or banned.
 * If a restriction is found, it automatically logs them out in real-time.
 */
function isLoggedIn(): bool {
    if (empty($_SESSION['user_id'])) {
        return false;
    }

    // Real-time status validation: Check the database to ensure they haven't been banned or suspended
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT status FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $status = $stmt->fetchColumn();

        if ($status && $status !== 'active') {
            $_SESSION = [];
            session_destroy();
            return false;
        }
    } catch (Exception $e) {
        // Fallback to true if database is temporarily unavailable but session exists
    }

    return true;
}

function isAdmin(): bool {
    return isLoggedIn() && ($_SESSION['role'] ?? '') === 'admin';
}

function currentUser(): array {
    return [
        'id'       => $_SESSION['user_id']  ?? null,
        'username' => $_SESSION['username'] ?? 'Guest',
        'role'     => $_SESSION['role']     ?? 'guest',
    ];
}

// Hard gate — used only by admin pages and POST handlers
function requireLogin(): void {
    if (!isLoggedIn()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
        redirectTo('index.php?prompt=login');
    }
}

function requireAdmin(): void {
    requireLogin();
    if (!isAdmin()) {
        redirectTo('dashboard.php?error=no_access');
    }
}

/** Send logged-in users to the correct home for their role. */
function redirectIfLoggedIn(): void {
    if (!isLoggedIn()) {
        return;
    }
    if (isAdmin()) {
        redirectTo('admin/admdashboard.php');
    }
    redirectTo('dashboard.php');
}

/** Block admins from the user dashboard. */
function requireUserDashboard(): void {
    requireLogin();
    if (isAdmin()) {
        redirectTo('admin/admdashboard.php');
    }
}

function logout(): void {
    $_SESSION = [];
    session_destroy();
    redirectTo('index.php');
}
?>