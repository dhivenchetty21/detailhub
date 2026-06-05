<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.php');
    exit;
}

$username = trim($_POST['username'] ?? '');
$email    = trim($_POST['email']    ?? '');
$password = trim($_POST['password'] ?? '');
$confirm  = trim($_POST['confirm']  ?? '');

$error = '';

if (empty($username) || empty($email) || empty($password)) {
    $error = 'All fields are required.';
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $error = 'Please enter a valid email address.';
} elseif (strlen($password) < 4) {
    $error = 'Password must be at least 4 characters.';
} elseif ($password !== $confirm) {
    $error = 'Passwords do not match.';
} else {
    $db = getDB();

    $stmt = $db->prepare("SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1");
    $stmt->execute([$username, $email]);
    if ($stmt->fetch()) {
        $error = 'Username or email already registered.';
    } else {
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $ins  = $db->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, 'user')");
        $ins->execute([$username, $email, $hash]);

        $_SESSION['register_success'] = 'Account created! You can now log in.';
        header('Location: ../index.php');
        exit;
    }
}

$_SESSION['register_error'] = $error;
header('Location: ../index.php?tab=register');
exit;
?>