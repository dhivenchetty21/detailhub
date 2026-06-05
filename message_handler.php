<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

requireLogin();

$db   = getDB();
$user = currentUser();

$recipient_id   = intval($_POST['recipient_id']   ?? 0);
$transaction_id = intval($_POST['transaction_id'] ?? 0) ?: null;
$body           = trim($_POST['body'] ?? '');

if (empty($body) || $recipient_id < 1) {
    header('Location: ../dashboard.php#messages');
    exit;
}

$stmt = $db->prepare("
    INSERT INTO messages (sender_id, recipient_id, transaction_id, body)
    VALUES (?, ?, ?, ?)
");
$stmt->execute([$user['id'], $recipient_id, $transaction_id, $body]);

header('Location: ../dashboard.php#messages');
exit;
?>

